<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Video\PostsVideos;
use Tests\Support\ImageFormatFixtures;

final class ShareVariantTest extends HttpTestCase {
  use ImageFormatFixtures;
  use PostsVideos;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->token = $this->actor('owner');
  }

  /**
   * @param array<string, int|string> $query
   */
  #[Test]
  #[TestWith([['width' => -5], 'width'])]
  #[TestWith([['width' => 0], 'width'])]
  #[TestWith([['width' => 'wide'], 'width'])]
  #[TestWith([['height' => -5], 'height'])]
  #[TestWith([['height' => 0, 'width' => 30], 'height'])]
  #[TestWith([['filter' => 'bogus'], 'filter'])]
  #[TestWith([['filter' => 'NOIR'], 'filter'])]
  #[TestWith([['filter' => ''], 'filter'])]
  #[TestWith([['format' => 'a/b'], 'format'])]
  #[TestWith([['format' => 'mp3'], 'format'])]
  #[TestWith([['format' => 'mp4'], 'format'])]
  #[TestWith([['format' => 'svg'], 'format'])]
  #[TestWith([['format' => 'heic', 'width' => 30], 'format'])]
  public function aShareThatNoLinkCouldOpenIsRefusedByTheNameOfItsField(array $query, string $property): void {
    $id = $this->stored('png');

    $this->assertRefused($id, $query, $property);
  }

  #[Test]
  #[TestWith(['svg', 'png'])]
  #[TestWith(['ico', 'webp'])]
  #[TestWith(['mp4', 'webm'])]
  #[TestWith(['mp4', 'mp3'])]
  #[TestWith(['mp4', 'svg'])]
  public function aFormatTheFileIsNeverServedInIsRefused(string $source, string $format): void {
    $id = $this->stored($source);

    $this->assertRefused($id, ['format' => $format], 'format');
  }

  #[Test]
  #[TestWith(['png', 'png', 'image/png'])]
  #[TestWith(['png', 'jpg', 'image/jpeg'])]
  #[TestWith(['png', 'jpeg', 'image/jpeg'])]
  #[TestWith(['png', 'webp', 'image/webp'])]
  #[TestWith(['png', 'WEBP', 'image/webp'])]
  #[TestWith(['png', 'avif', 'image/avif'])]
  #[TestWith(['png', 'gif', 'image/gif'])]
  #[TestWith(['png', 'bmp', 'image/bmp'])]
  #[TestWith(['svg', 'svg', 'image/svg+xml'])]
  #[TestWith(['ico', 'ico', 'image/vnd.microsoft.icon'])]
  #[TestWith(['mp4', 'mp4', 'video/mp4'])]
  public function aFormatTheFileIsServedInOpens(string $source, string $format, string $contentType): void {
    $id = $this->stored($source);

    $this->assertOpens($id, ['format' => $format], $format, $contentType);
  }

  #[Test]
  #[TestWith(['original'])]
  #[TestWith([''])]
  public function aShareWithoutAnotherFormatKeepsTheOriginal(string $format): void {
    $id = $this->stored('png');

    $this->assertOpens($id, ['format' => $format], 'png', 'image/png');
  }

  #[Test]
  #[TestWith(['width=-5'])]
  #[TestWith(['width=abc'])]
  #[TestWith(['crop=maybe'])]
  #[TestWith(['filter=blur'])]
  #[TestWith(['width=300'])]
  public function aRefusedQueryIsAnsweredTheSameWhetherTheFileExistsOrNot(string $query): void {
    $answers = [];
    $nonOwner = $this->actor('nonOwner');

    foreach ([$this->stored('png'), $this->stored('mp4'), '11111111-2222-4333-8444-555555555555'] as $file) {
      foreach ([null, $nonOwner] as $token) {
        $this->connection();
        self::assertSame(404, $this->apiRequest('GET', \sprintf('/api/media/%s.png?%s', $file, $query), $token), $this->answer());
        $answers[] = $this->answer();
      }
    }

    self::assertCount(1, \array_unique($answers));
  }

  /**
   * @param array<string, int|string> $query
   */
  #[Test]
  #[TestWith([['width' => 200], 'width'])]
  #[TestWith([['format' => 'mp4', 'crop' => 1], 'crop'])]
  #[TestWith([['format' => 'original', 'filter' => 'noir'], 'filter'])]
  #[TestWith([['format' => 'webp', 'width' => -5], 'width'])]
  #[TestWith([['format' => 'webp', 'width' => 0], 'width'])]
  public function aVideoIsSharedUnchangedAndOnlyItsPosterIsShaped(array $query, string $property): void {
    $this->assertRefused($this->stored('mp4'), $query, $property);
  }

  private function stored(string $source): string {
    $this->connection();

    if ($source === 'mp4') {
      return $this->storedVideo('clip.mp4', $this->token);
    }

    self::assertSame(201, $this->postVideo($this->uploadedImage($source, $this->imageBytes($source, 60, 40)), $this->token), $this->answer());

    return $this->extractId($this->answer());
  }

  /**
   * @param array<string, int|string> $query
   */
  private function share(string $id, array $query): int {
    $this->connection();

    return $this->apiRequest('POST', \sprintf('/api/media/%s/shares?%s', $id, \http_build_query($query)), $this->token);
  }

  /**
   * @param array<string, int|string> $query
   */
  private function assertRefused(string $id, array $query, string $property): void {
    self::assertSame(400, $this->share($id, $query), $this->answer());
    /** @var array{error: array{violations?: list<array{property: string, message: string}>}} $payload */
    $payload = $this->responsePayload();
    self::assertSame([$property], \array_column($payload['error']['violations'] ?? [], 'property'), $this->answer());
    self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM share WHERE resource_id = ?', [$id]));
  }

  /**
   * @param array<string, int|string> $query
   */
  private function assertOpens(string $id, array $query, string $extension, string $contentType): void {
    self::assertSame(201, $this->share($id, $query), $this->answer());
    $this->publishShare($this->token, $this->extractId($this->answer()));
    $this->connection();

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s.%s', $id, $extension)));
    self::assertSame($contentType, $this->client->getResponse()->headers->get('Content-Type'));
  }
}
