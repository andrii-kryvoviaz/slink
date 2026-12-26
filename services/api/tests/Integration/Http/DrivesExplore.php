<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Media\Domain\Enum\MediaFormat;
use Slink\Shared\Domain\ValueObject\ID;

trait DrivesExplore {
  private function explore(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager->getConnection();
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function exploreItems(): array {
    return $this->explore()->fetchAllAssociative(
      <<<'SQL'
        SELECT i.uuid, i.feed_id, i.root_id, i.resource_id, i.group_id, i.position, i.added_by, i.added_at
        FROM item i JOIN feed f ON f.uuid = i.root_id
        WHERE f.type = 'explore'
        ORDER BY i.resource_id
        SQL,
    );
  }

  /**
   * @return list<mixed>
   */
  private function explored(): array {
    return \array_column($this->exploreItems(), 'resource_id');
  }

  private function insertExploreItem(string $imageId, ?Connection $connection = null): void {
    self::assertSame(1, ($connection ?? $this->explore())->executeStatement(
      <<<'SQL'
        INSERT INTO item (uuid, feed_id, root_id, resource_id, position, added_by, added_at)
        SELECT ?, f.uuid, f.uuid, r.uuid, 1.0, r.user_id, r.created_at
        FROM feed f JOIN resource r ON r.uuid = ?
        WHERE f.type = 'explore'
        SQL,
      [ID::generate()->toString(), $imageId],
    ), 'There is no explore feed to add the image to.');
  }

  private function deleteExploreItem(string $imageId, ?Connection $connection = null): void {
    self::assertSame(1, ($connection ?? $this->explore())->executeStatement(
      "DELETE FROM item WHERE resource_id = ? AND root_id = (SELECT uuid FROM feed WHERE type = 'explore')",
      [$imageId],
    ), 'The image has no explore item.');
  }

  private function allowOnlyPublicImages(bool $enabled = true): void {
    $this->saveSettings('media', [
      'maxSize' => '15M',
      'allowedFormats' => MediaFormat::Png->bit(),
      'allowOnlyPublicMedia' => $enabled,
      'enableDeduplication' => false,
    ]);
    $this->saveSettings('image', [
      'stripExifMetadata' => true,
      'compressionQuality' => 80,
    ]);
  }

  /**
   * @return list<mixed>
   */
  private function exploreList(?string $token = null): array {
    $this->explore();
    self::assertSame(200, $this->sendJson('GET', '/api/images?limit=50', $token));
    /** @var list<array{id: string}> $rows */
    $rows = $this->responsePayload()['data'];

    return \array_column($rows, 'id');
  }

  private function reportedPublic(string $imageId, string $token): mixed {
    $this->explore();
    self::assertSame(200, $this->sendJson('GET', \sprintf('/api/image/%s/detail', $imageId), $token));
    /** @var array<string, mixed> $detail */
    $detail = $this->responsePayload()['data'];

    return $detail['isPublic'] ?? null;
  }
}
