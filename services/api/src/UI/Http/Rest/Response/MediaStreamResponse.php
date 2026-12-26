<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use InvalidArgumentException;
use RuntimeException;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MediaStreamResponse extends StreamedResponse {
  private const int CHUNK_SIZE = 65_536;

  private bool $view = false;

  public static function fromItem(Item $item, Request $request): self {
    $stream = $item->resource;

    if (!$stream instanceof FileStream) {
      throw new InvalidArgumentException('Resource must be a file stream');
    }

    $range = ByteRange::fromHeader(self::requestedRange($request), $stream->size());

    if ($range === null) {
      $stream->close();

      return self::unsatisfiable($stream->size());
    }

    $response = new self(static fn () => self::transmit($stream, $range), self::HTTP_OK, [
      'Content-Type' => $item->type,
      'Content-Length' => (string) $range->length,
      'Accept-Ranges' => 'bytes',
    ]);
    $response->setCache($item->cachePolicy->toPayload());
    SvgPolicy::apply($response, $item->type);

    if ($range->partial) {
      $response->setStatusCode(self::HTTP_PARTIAL_CONTENT);
      $response->headers->set('Content-Range', $range->contentRange());
    }

    if ($request->isMethod('HEAD')) {
      $stream->close();

      return $response;
    }

    $response->view = $range->start === 0;

    return $response;
  }

  public function countsAsView(): bool {
    return $this->view;
  }

  private static function requestedRange(Request $request): ?string {
    if ($request->isMethod('HEAD') || $request->headers->has('If-Range')) {
      return null;
    }

    return $request->headers->get('Range');
  }

  private static function unsatisfiable(int $size): self {
    return new self(static function (): void {}, self::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE, [
      'Accept-Ranges' => 'bytes',
      'Content-Range' => \sprintf('bytes */%d', $size),
    ]);
  }

  private static function transmit(FileStream $stream, ByteRange $range): void {
    $output = \fopen('php://output', 'wb');

    if ($output === false) {
      throw new RuntimeException('Unable to open the output stream');
    }

    $limit = (int) \ini_get('max_execution_time');
    \set_time_limit(0);

    try {
      $offset = $range->start;
      $remaining = $range->length;

      while ($remaining > 0 && !\connection_aborted()) {
        $copied = $stream->copyTo($output, $offset, \min(self::CHUNK_SIZE, $remaining));

        if ($copied === 0) {
          break;
        }

        $offset += $copied;
        $remaining -= $copied;
      }
    } finally {
      \fclose($output);
      $stream->close();
      \set_time_limit($limit);
    }
  }
}
