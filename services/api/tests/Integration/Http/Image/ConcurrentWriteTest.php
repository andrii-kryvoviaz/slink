<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\Double\RivalImageStore;
use Tests\Integration\Http\HttpTestCase;

final class ConcurrentWriteTest extends HttpTestCase {
  private string $_token;

  private string $_image;

  private RivalImageStore $_store;

  protected function setUp(): void {
    parent::setUp();
    /** @var RivalImageStore $store */
    $store = static::getContainer()->get(RivalImageStore::class);
    $this->_store = $store;
    $this->createUser('concurrent-owner@local.test', 'concurrentowner', self::PASSWORD);
    $this->_token = $this->login('concurrentowner', self::PASSWORD);
    $this->_image = $this->uploadImage($this->_token, false);
  }

  #[Test]
  public function itAppliesAnUpdateThatRacedAnotherWrite(): void {
    $this->_store->rival(1);

    self::assertContains($this->update(['description' => 'mine']), [200, 204]);
    self::assertSame('mine', $this->detail()['description'] ?? null);
  }

  #[Test]
  public function itAppliesABatchItemThatRacedAnotherWrite(): void {
    $this->_store->rival(1);

    $status = $this->apiRequest(
      'PATCH',
      '/api/images/batch',
      $this->_token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['imageIds' => [$this->_image], 'isPublic' => true], JSON_THROW_ON_ERROR),
    );

    self::assertSame(200, $status);
    self::assertSame(['processed' => [$this->_image], 'failed' => []], $this->responsePayload());
    self::assertTrue($this->detail()['isPublic'] ?? null);
  }

  #[Test]
  public function itRejectsAnUpdateThatKeepsLosingTheRace(): void {
    $this->_store->rival(\PHP_INT_MAX);

    self::assertSame(409, $this->update(['description' => 'mine']));
    self::assertNotSame('mine', $this->detail()['description'] ?? null);
  }

  /**
   * @param array<string, mixed> $body
   */
  private function update(array $body): int {
    return $this->apiRequest(
      'PATCH',
      '/api/image/' . $this->_image,
      $this->_token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function detail(): array {
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/image/%s/detail', $this->_image), $this->_token));

    /** @var array{data?: array<string, mixed>} $payload */
    $payload = $this->responsePayload();

    return $payload['data'] ?? [];
  }
}
