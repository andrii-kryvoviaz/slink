<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CollectionArchiveResponse extends StreamedResponse {
  public static function forArchive(
    PreparedCollectionArchive $archive,
    CollectionArchiveWriterInterface $writer,
    LoggerInterface $logger,
  ): self {
    $response = new self(static function () use ($archive, $writer, $logger): void {
      if (function_exists('set_time_limit')) {
        set_time_limit(0);
      }

      try {
        $stream = fopen('php://output', 'wb');
        if ($stream === false) {
          throw new RuntimeException('Unable to open the archive output stream');
        }

        $writer->write($archive, $stream);
      } catch (Throwable $exception) {
        $logger->error('Collection archive download aborted mid-stream', ['exception' => $exception]);
      }
    });

    $format = $writer->format();
    $attachment = new Attachment($archive->getName(), $format->extension());

    $response->headers->set('Content-Type', $format->mimeType());
    $response->headers->set('Content-Length', (string) $archive->getSize());
    $response->headers->set(
      'Content-Disposition',
      $attachment->disposition(),
    );
    $response->headers->set('Cache-Control', 'private, no-store');
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    $response->headers->set('X-Accel-Buffering', 'no');

    return $response;
  }
}
