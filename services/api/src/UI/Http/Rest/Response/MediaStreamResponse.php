<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use InvalidArgumentException;
use RuntimeException;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Enum\ViewCount;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MediaStreamResponse extends StreamedResponse {
  public const int RANGE_LIMIT = 8_388_608;

  private const int CHUNK_SIZE = 65_536;

  private bool $view = false;

  public static function fromItem(Item $item, Request $request): self {
    $stream = $item->resource;

    if (!$stream instanceof FileStream) {
      throw new InvalidArgumentException('Resource must be a file stream');
    }

    $etag = self::etag($stream);
    $range = ByteRange::fromHeader(self::requestedRange($request, $etag), $stream->size());

    if ($range === null) {
      $stream->close();

      return self::unsatisfiable($stream->size());
    }

    if ($stream->version() !== null && $stream->path() === null) {
      $range = $range->limit(self::RANGE_LIMIT);
    }

    $response = new self(static fn () => self::transmit($stream, $range), self::HTTP_OK, [
      'Content-Type' => $item->type,
      'Content-Length' => (string) $range->length,
      'Accept-Ranges' => 'bytes',
    ]);
    $response->setCache($item->cachePolicy->toPayload());
    $response->setEtag($etag);
    SvgPolicy::apply($response, $item->type);

    if ($range->partial) {
      $response->setStatusCode(self::HTTP_PARTIAL_CONTENT);
      $response->headers->set('Content-Range', $range->contentRange());
    }

    if ($request->isMethod('HEAD')) {
      $stream->close();

      return $response;
    }

    $response->view = $item->views === ViewCount::Counted && $range->countsAsView();
    $path = self::sendfile($stream, $request);

    if ($path !== null) {
      $response->handOver($path, $range);
      $stream->close();
    }

    return $response;
  }

  public function countsAsView(): bool {
    return $this->view;
  }

  private static function etag(FileStream $stream): ?string {
    $version = $stream->version();

    if ($version === null) {
      return null;
    }

    return \sprintf('"%s"', $version);
  }

  private static function requestedRange(Request $request, ?string $etag): ?string {
    if ($request->isMethod('HEAD')) {
      return null;
    }

    $condition = $request->headers->get('If-Range');

    if ($condition !== null && $condition !== $etag) {
      return null;
    }

    return $request->headers->get('Range');
  }

  private static function sendfile(FileStream $stream, Request $request): ?string {
    $path = $stream->path();

    if ($path === null || !$request->server->getBoolean('SLINK_SENDFILE')) {
      return null;
    }

    return \realpath($path) ?: null;
  }

  private function handOver(string $path, ByteRange $range): void {
    $this->setStatusCode(self::HTTP_OK);
    $this->headers->remove('Content-Length');
    $this->headers->remove('Content-Range');
    $this->headers->add([
      'X-Accel-Root' => \dirname($path),
      'X-Accel-Redirect' => '/' . \rawurlencode(\basename($path)),
    ]);

    if ($range->partial) {
      $this->headers->set('X-Accel-Range', $range->header());
    }

    $this->setCallback(static function (): void {});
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
      $stream->seek($offset, $remaining);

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
