<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class DateAnswerTest extends HttpTestCase {
  use DrivesRoutes;

  private string $zone = '';

  protected function setUp(): void {
    parent::setUp();

    $this->zone = \date_default_timezone_get();
    \date_default_timezone_set('Asia/Tokyo');
  }

  protected function tearDown(): void {
    \date_default_timezone_set($this->zone);

    parent::tearDown();
  }

  private function assertDate(mixed $date, string $field): void {
    self::assertIsArray($date, $field);
    self::assertIsInt($date['timestamp'] ?? null, $field);
    self::assertSame(
      ['formattedDate' => \date('Y-m-d H:i:s', $date['timestamp']), 'timestamp' => $date['timestamp']],
      $date,
      $field,
    );
  }

  /**
   * @param array<string, mixed> $row
   */
  private function assertDates(array $row, string ...$fields): void {
    foreach ($fields as $field) {
      $this->assertDate($row[$field] ?? null, $field);
    }
  }

  #[Test]
  public function mediaCollectionsAndFeedsAnswerDatesInOneForm(): void {
    $this->bootActors();
    $image = $this->image();
    $collection = $this->collection($image);
    $this->succeed('PATCH', '/api/media/' . $image, 'owner', ['description' => 'a harbour']);

    $this->assertDates($this->answer('/api/media/' . $image), 'createdAt', 'updatedAt');
    $this->assertDates($this->data('/api/media')[0], 'createdAt', 'updatedAt');
    $this->assertDates($this->data('/api/collections')[0], 'createdAt');
    $this->assertDates($this->data(\sprintf('/api/feeds/%s/items', $collection))[0], 'addedAt');

    $this->succeed('PATCH', '/api/collections/' . $collection, 'owner', ['name' => 'pier']);
    $read = $this->answer('/api/collections/' . $collection)['data'];
    self::assertIsArray($read);
    $this->assertDates($read, 'createdAt', 'updatedAt');
  }

  #[Test]
  public function sharesAnswerDatesInOneForm(): void {
    $this->bootActors();
    $collection = $this->collection($this->image());
    $path = '/api/collections/' . $collection;
    $share = $this->createCollectionShare($this->ownerToken, $collection);
    self::assertNull($this->responsePayload()['expiresAt']);
    $this->publishShare($this->ownerToken, $share);
    self::assertNull($this->data('/api/shares')[0]['expiresAt']);
    $this->setShareExpiration($this->ownerToken, $share, $this->futureIso(3600));

    $this->assertDates($this->data('/api/shares')[0], 'createdAt', 'expiresAt');
    $this->assertDates($this->data($path . '/shares')[0], 'createdAt', 'expiresAt');
    self::assertSame(200, $this->call('POST', $path . '/shares'), $this->content());
    $this->assertDates($this->responsePayload(), 'expiresAt');

    $read = $this->answer($path)['data'];
    self::assertIsArray($read);
    self::assertIsArray($read['sharing']);
    $this->assertDates($read['sharing'], 'expiresAt');
  }

  #[Test]
  public function apiKeysAndNotificationsAnswerDatesInOneForm(): void {
    $this->bootActors();
    $image = $this->image(true);
    $this->createApiKey($this->ownerToken, $this->futureIso(3600));
    $this->succeed('POST', \sprintf('/api/media/%s/bookmark', $image), 'nonOwner');

    $key = $this->data('/api/user/api-keys')[0];
    $this->assertDates($key, 'createdAt', 'expiresAt');
    self::assertNull($key['lastUsedAt']);
    $this->assertDates($this->data('/api/notifications')[0], 'createdAt');
  }
}
