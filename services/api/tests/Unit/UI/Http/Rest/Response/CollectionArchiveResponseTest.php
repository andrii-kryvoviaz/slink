<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Symfony\Component\HttpFoundation\Response;
use UI\Http\Rest\Response\CollectionArchiveResponse;

final class CollectionArchiveResponseTest extends TestCase {
  #[Test]
  public function itReturnsAZipAttachmentWithTheCollectionNameAndExactLength(): void {
    $response = CollectionArchiveResponse::forArchive($this->archive('Summer trip'));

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
    $response = CollectionArchiveResponse::forArchive($this->archive('Лето'));

    $disposition = (string) $response->headers->get('Content-Disposition');

    $this->assertStringContainsString("filename*=utf-8''", $disposition);
    $this->assertStringContainsString('filename=Leto.zip', $disposition);
  }

  #[Test]
  public function itSanitizesTransliteratedFractionsInTheFallback(): void {
    $response = CollectionArchiveResponse::forArchive($this->archive('Plan ½'));
    $this->assertStringContainsString('filename="Plan 1 2.zip"', (string) $response->headers->get('Content-Disposition'));
  }

  #[Test]
  public function itStreamsThePreparedArchive(): void {
    $response = CollectionArchiveResponse::forArchive($this->archive('Summer trip'));

    ob_start();
    $response->sendContent();
    $body = (string) ob_get_clean();

    $this->assertSame(str_repeat('x', 150), $body);
  }

  private function archive(string $name): PreparedCollectionArchive {
    return new PreparedCollectionArchive($name, ArchiveFormat::Zip, 150, static function ($output): void {
      fwrite($output, str_repeat('x', 150));
    });
  }
}
