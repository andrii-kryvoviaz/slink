<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

final class ImageSearchTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->createUser('owner@local.test', 'harbor', self::PASSWORD);
    $this->createUser('non-owner@local.test', 'meadow', self::PASSWORD);

    $this->ownerToken = $this->login('harbor', self::PASSWORD);
    $this->nonOwnerToken = $this->login('meadow', self::PASSWORD);

    self::assertContains($this->updateDisplayName($this->ownerToken, 'Olena Shore'), [200, 204]);
    self::assertContains($this->updateDisplayName($this->nonOwnerToken, 'Taras Field'), [200, 204]);
  }

  private function uploadDescribed(string $token, string $description): string {
    $status = $this->uploadImageWithFields($token, ['isPublic' => 'true', 'description' => $description]);
    self::assertSame(201, $status, 'Upload failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  /**
   * @param array<string, string> $query
   * @return list<string>
   */
  private function listIds(string $path, string $token, array $query = []): array {
    $status = $this->apiRequest('GET', $path . '?' . \http_build_query(['limit' => 50, ...$query]), $token);
    self::assertSame(200, $status, 'Image list failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var list<array{id: string, resource?: array{id: string}}> $rows */
    $rows = $this->responsePayload()['data'] ?? [];

    return \array_map(static fn (array $row): string => $row['resource']['id'] ?? $row['id'], $rows);
  }

  #[Test]
  public function historyHoldsOnlyImagesOfTheUser(): void {
    $this->bootActors();
    $ownerImage = $this->uploadDescribed($this->ownerToken, 'sunset');
    $nonOwnerImage = $this->uploadDescribed($this->nonOwnerToken, 'sunset');

    self::assertSame([$ownerImage], $this->listIds('/api/media', $this->ownerToken));
    self::assertSame([$ownerImage], $this->listIds('/api/media', $this->ownerToken, ['searchTerm' => 'sunset']));
    self::assertSame([$nonOwnerImage], $this->listIds('/api/media', $this->nonOwnerToken));
  }

  /**
   * @param list<string> $expected
   */
  #[Test]
  #[TestWith(['user', 'HARBOR', ['tagged', 'plain']], 'username')]
  #[TestWith(['user', 'olena', ['tagged', 'plain']], 'display name')]
  #[TestWith(['user', 'sunset', []], 'user search skips descriptions')]
  #[TestWith(['description', 'SUNSET', ['tagged', 'plain']], 'description')]
  #[TestWith(['description', 'harbor', ['mention']], 'description search skips users')]
  #[TestWith(['description', "don't", ['mention']], 'description with an apostrophe')]
  #[TestWith(['hashtag', 'sunset', ['tagged']], 'hashtag')]
  #[TestWith(['hashtag', '#SUNSET', ['tagged']], 'hashtag with prefix')]
  #[TestWith([null, 'harbor', ['tagged', 'plain', 'mention']], 'anywhere by username or description')]
  #[TestWith([null, 'taras', ['mention']], 'anywhere by display name')]
  public function searchMatchesTheChosenField(?string $searchBy, string $searchTerm, array $expected): void {
    $this->bootActors();
    $images = [
      'tagged' => $this->uploadDescribed($this->ownerToken, 'evening #sunset'),
      'plain' => $this->uploadDescribed($this->ownerToken, 'a sunset'),
      'mention' => $this->uploadDescribed($this->nonOwnerToken, "boats don't leave the harbor"),
    ];
    $query = \array_filter(['searchTerm' => $searchTerm, 'searchBy' => $searchBy]);

    self::assertEqualsCanonicalizing(
      $expected,
      \array_keys(\array_intersect($images, $this->listIds('/api/feeds/explore/items', $this->ownerToken, $query))),
    );
  }
}
