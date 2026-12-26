<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Shared\Domain\ValueObject\ID;

trait DrivesFeeds {
  private const array SUCCESS = [200, 201, 204];

  private function database(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager->getConnection();
  }

  /**
   * @param list<string> $resourceIds
   */
  private function addToFeed(?string $token, string $feedId, array $resourceIds): int {
    $this->database();

    return $this->sendJson('POST', \sprintf('/api/feeds/%s/items', $feedId), $token, ['resourceIds' => $resourceIds]);
  }

  /**
   * @param list<string> $resourceIds
   */
  private function removeFromFeed(?string $token, string $feedId, array $resourceIds): int {
    $this->database();

    return $this->sendJson('DELETE', \sprintf('/api/feeds/%s/items', $feedId), $token, ['resourceIds' => $resourceIds]);
  }

  /**
   * @param array<string, string> $place
   */
  private function moveItem(?string $token, string $feedId, string $itemId, array $place): int {
    $this->database();

    return $this->sendJson('PATCH', \sprintf('/api/feeds/%s/items/%s', $feedId, $itemId), $token, $place);
  }

  private function assertSucceeded(int $status): void {
    self::assertContains($status, self::SUCCESS, (string) $this->client->getResponse()->getContent());
  }

  private function added(?string $token, string $feedId, string ...$resourceIds): void {
    $this->assertSucceeded($this->addToFeed($token, $feedId, \array_values($resourceIds)));
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function items(string $rootId): array {
    return $this->database()->fetchAllAssociative(
      'SELECT uuid, feed_id, root_id, resource_id, group_id, position, added_by, added_at FROM item WHERE root_id = ? ORDER BY position DESC, uuid',
      [$rootId],
    );
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function everyItem(): array {
    return $this->database()->fetchAllAssociative('SELECT * FROM item ORDER BY uuid');
  }

  /**
   * @return list<mixed>
   */
  private function listed(string $rootId): array {
    return \array_column($this->items($rootId), 'resource_id');
  }

  private function itemOf(string $rootId, string $resourceId): string {
    $itemId = $this->database()->fetchOne(
      'SELECT uuid FROM item WHERE root_id = ? AND resource_id = ?',
      [$rootId, $resourceId],
    );
    self::assertIsString($itemId, 'The resource has no item under this root.');

    return $itemId;
  }

  private function seedGroup(string $rootId): string {
    $groupId = ID::generate()->toString();
    $database = $this->database();
    $database->executeStatement(
      "INSERT INTO feed (uuid, type, root_id, name) VALUES (?, 'group', ?, 'Trip')",
      [$groupId, $rootId],
    );
    $database->executeStatement(
      'INSERT INTO item (uuid, feed_id, root_id, group_id, position, added_by, added_at)
        SELECT ?, ?, ?, ?, 1.0, user_id, ? FROM resource WHERE uuid = ?',
      [ID::generate()->toString(), $rootId, $rootId, $groupId, '2025-01-01 00:00:00', $rootId],
    );

    return $groupId;
  }

  private function putIntoGroup(string $groupId, string $rootId, string $resourceId): void {
    self::assertSame(1, $this->database()->executeStatement(
      'UPDATE item SET feed_id = ? WHERE root_id = ? AND resource_id = ?',
      [$groupId, $rootId, $resourceId],
    ));
  }

  private function placeAt(string $itemId, string $position): void {
    self::assertSame(1, $this->database()->executeStatement(
      \sprintf('UPDATE item SET position = %s WHERE uuid = ?', $position),
      [$itemId],
    ));
  }

  private function coverOf(?string $token, string $collectionId): string {
    $this->database();
    $status = $this->apiRequest('GET', \sprintf('/api/collections/%s/cover', $collectionId), $token);
    self::assertSame(200, $status);

    return $this->client->getInternalResponse()->getContent();
  }

  private function coverInOrder(string $token, string ...$imageIds): string {
    $reference = $this->createCollection($token);

    foreach ($imageIds as $imageId) {
      $this->added($token, $reference, $imageId);
    }

    return $this->coverOf($token, $reference);
  }

  /**
   * @return list<string>
   */
  private function zippedFiles(?string $token, string $collectionId): array {
    $this->database();
    $status = $this->apiRequest('GET', \sprintf('/api/collections/%s/download', $collectionId), $token);
    self::assertSame(200, $status);

    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_feed_zip_');
    \file_put_contents($path, $this->client->getInternalResponse()->getContent());
    $zip = new \ZipArchive();
    self::assertTrue($zip->open($path));
    $files = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
      [$number, $fileName] = \explode('-', (string) $zip->getNameIndex($index), 2);
      $files[(int) $number] = $fileName;
    }

    $zip->close();
    \unlink($path);
    \ksort($files);

    return \array_values($files);
  }

  /**
   * @return list<string>
   */
  private function fileNames(string ...$imageIds): array {
    return \array_values(\array_map(
      fn (string $imageId): string => (string) $this->database()->fetchOne('SELECT file_name FROM media WHERE uuid = ?', [$imageId]),
      $imageIds,
    ));
  }
}
