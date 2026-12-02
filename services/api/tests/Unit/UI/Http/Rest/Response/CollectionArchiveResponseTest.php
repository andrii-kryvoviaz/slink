<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Symfony\Component\HttpFoundation\Response;
use UI\Http\Rest\Response\CollectionArchiveResponse;

final class CollectionArchiveResponseTest extends TestCase {
  #[Test]
  public function itReturnsAZipAttachmentWithTheCollectionNameAndExactLength(): void {
    $response = CollectionArchiveResponse::forArchive($this->archive('Summer trip'), $this->writer(), new NullLogger());

    $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
    $this->assertSame('application/zip', $response->headers->get('Content-Type'));
    $this->assertSame('150', $response->headers->get('Content-Length'));
    $cacheControl = (string) $response->headers->get('Cache-Control');
    $this->assertStringContainsString('private', $cacheControl);
    $this->assertStringContainsString('no-store', $cacheControl);
    $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    $this->assertSame('no', $response->headers->get('X-Accel-Buffering'));
    $this->assertStringContainsString(
      'attachment; filename="Summer trip.zip"',
      (string) $response->headers->get('Content-Disposition'),
    );
  }

  #[Test]
  public function itFallsBackToAnAsciiFileNameForNonAsciiCollectionNames(): void {
    $response = CollectionArchiveResponse::forArchive($this->archive('Лето'), $this->writer(), new NullLogger());

    $disposition = (string) $response->headers->get('Content-Disposition');

    $this->assertStringContainsString("filename*=utf-8''", $disposition);
    $this->assertStringContainsString('filename=Leto.zip', $disposition);
  }

  #[Test]
  public function itSanitizesTransliteratedFractionsInTheFallback(): void {
    $response = CollectionArchiveResponse::forArchive($this->archive('Plan ½'), $this->writer(), new NullLogger());
    $this->assertStringContainsString('filename="Plan 1 2.zip"', (string) $response->headers->get('Content-Disposition'));
  }

  #[Test]
  public function itStopsWritingAndLogsWhenTheArchiveFailsMidStream(): void {
    $writer = $this->writer();
    $writer->method('write')->willReturnCallback(static function (): void {
      echo 'partial';
      throw new RuntimeException('storage went away');
    });
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects(self::once())->method('error')->with(
      self::stringContains('aborted'),
      self::callback(static fn (array $context): bool => $context['exception'] instanceof RuntimeException),
    );

    $response = CollectionArchiveResponse::forArchive($this->archive('Summer trip'), $writer, $logger);

    ob_start();
    $response->sendContent();
    $body = (string) ob_get_clean();

    $this->assertSame('partial', $body);
    $this->assertLessThan((int) $response->headers->get('Content-Length'), strlen($body));
  }

  private function archive(string $name): PreparedCollectionArchive {
    return new PreparedCollectionArchive($name, [
      'image-1.jpg' => new ArchiveFile('0001-image-1.jpg', 14),
    ], 150);
  }

  private function writer(): CollectionArchiveWriterInterface&\PHPUnit\Framework\MockObject\Stub {
    $writer = $this->createStub(CollectionArchiveWriterInterface::class);
    $writer->method('format')->willReturn(ArchiveFormat::Zip);

    return $writer;
  }
}
