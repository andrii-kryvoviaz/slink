<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

final class BatchCollectionsTest extends HttpTestCase {
  use DrivesContracts;

  private function itemCount(string $collectionId, string $imageId): int {
    return (int) $this->entityManager()->getConnection()->fetchOne(
      'SELECT COUNT(*) FROM item WHERE root_id = ? AND resource_id = ?',
      [$collectionId, $imageId],
    );
  }

  /**
   * @param list<string> $ids
   * @param array{add?: list<mixed>, remove?: list<mixed>} $change
   */
  private function change(string $token, array $ids, array $change): int {
    $this->entityManager()->clear();

    return $this->sendJson('POST', '/api/media/batch/collections', $token, ['ids' => $ids, ...$change]);
  }

  /**
   * @param list<string> $ids
   */
  private function assertProcessed(array $ids): void {
    self::assertSame(['processed' => $ids, 'failed' => []], $this->responsePayload());
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function everyItem(): array {
    return $this->entityManager()->getConnection()->fetchAllAssociative('SELECT * FROM item ORDER BY uuid');
  }

  #[Test]
  public function aRepeatedCollectionIdAddsTheImageOnce(): void {
    $token = $this->actor('owner');
    $imageId = $this->uploadImage($token, false);
    $collectionId = $this->createCollection($token);

    self::assertSame(200, $this->change($token, [$imageId, $imageId], ['add' => [$collectionId, $collectionId]]));

    $this->assertProcessed([$imageId]);
    self::assertSame(1, $this->itemCount($collectionId, $imageId));
  }

  #[Test]
  public function aBatchStoresTheAddedTimeInUtcLikeEveryOtherRoute(): void {
    $zone = \date_default_timezone_get();
    \date_default_timezone_set('Asia/Tokyo');

    try {
      $now = new \DateTimeImmutable();
      self::mockTime($now);
      $token = $this->actor('owner');
      $imageId = $this->uploadImage($token, false);
      $byFeed = $this->createCollection($token);
      $byBatch = $this->createCollection($token);

      $this->addImageToCollection($token, $byFeed, $imageId);
      self::assertSame(200, $this->change($token, [$imageId], ['add' => [$byBatch]]));

      $utc = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
      self::assertSame($utc, $this->addedAt($byFeed));
      self::assertSame($utc, $this->addedAt($byBatch));
    } finally {
      \date_default_timezone_set($zone);
    }
  }

  private function addedAt(string $collectionId): mixed {
    return $this->entityManager()->getConnection()->fetchOne('SELECT added_at FROM item WHERE root_id = ?', [$collectionId]);
  }

  #[Test]
  public function aCollectionInNeitherListStaysAsItIsOnEveryImage(): void {
    $token = $this->actor('owner');
    [$partial, $removed, $added] = [$this->createCollection($token), $this->createCollection($token), $this->createCollection($token)];
    $holder = $this->uploadImage($token, false);
    $other = $this->uploadImage($token, false);
    $this->addImageToCollection($token, $partial, $holder);
    $this->addImageToCollection($token, $removed, $holder);
    $this->addImageToCollection($token, $removed, $other);

    self::assertSame(200, $this->change($token, [$holder, $other], ['remove' => [$removed], 'add' => [$added]]));

    $this->assertProcessed([$holder, $other]);
    self::assertSame(1, $this->itemCount($partial, $holder));
    self::assertSame(0, $this->itemCount($partial, $other));

    foreach ([$holder, $other] as $imageId) {
      self::assertSame(0, $this->itemCount($removed, $imageId));
      self::assertSame(1, $this->itemCount($added, $imageId));
    }
  }

  #[Test]
  public function repeatingARequestChangesNothing(): void {
    $token = $this->actor('owner');
    $imageId = $this->uploadImage($token, false);
    [$removed, $added, $both] = [$this->createCollection($token), $this->createCollection($token), $this->createCollection($token)];
    $change = ['remove' => [$removed, $both], 'add' => [$added, $both]];
    $this->addImageToCollection($token, $removed, $imageId);

    self::assertSame(200, $this->change($token, [$imageId], $change));
    $items = $this->everyItem();
    self::assertEqualsCanonicalizing([$added, $both], \array_column($items, 'root_id'));

    self::assertSame(200, $this->change($token, [$imageId], $change));
    $this->assertProcessed([$imageId]);
    self::assertSame($items, $this->everyItem());
  }

  #[Test]
  #[TestWith(['foreign'])]
  #[TestWith(['unknown'])]
  #[TestWith(['explore'])]
  public function addingToACollectionTheOwnerCannotUseRefusesTheWholeRequest(string $kind): void {
    $token = $this->actor('owner');
    $nonOwnerToken = $this->actor('nonOwner');
    $imageId = $this->uploadImage($token, false);
    [$held, $own] = [$this->createCollection($token), $this->createCollection($token)];
    $this->addImageToCollection($token, $held, $imageId);
    $items = $this->everyItem();
    $refused = match ($kind) {
      'foreign' => $this->createCollection($nonOwnerToken),
      'explore' => (string) $this->entityManager()->getConnection()->fetchOne("SELECT uuid FROM feed WHERE type = 'explore'"),
      default => self::UNKNOWN_ID,
    };

    self::assertSame(404, $this->change($token, [$imageId, self::UNKNOWN_ID], ['remove' => [$held], 'add' => [$own, $refused]]));

    self::assertSame($items, $this->everyItem());
  }

  #[Test]
  public function removingFromACollectionTheOwnerCannotUseIsIgnored(): void {
    $token = $this->actor('owner');
    $nonOwnerToken = $this->actor('nonOwner');
    $imageId = $this->uploadImage($token, false);
    [$foreign, $held] = [$this->createCollection($nonOwnerToken), $this->createCollection($token)];
    $this->seedCollectionItem($foreign, $imageId);
    $this->addImageToCollection($token, $held, $imageId);

    self::assertSame(200, $this->change($token, [$imageId], ['remove' => [$foreign, self::UNKNOWN_ID, $held]]));

    $this->assertProcessed([$imageId]);
    self::assertSame(1, $this->itemCount($foreign, $imageId));
    self::assertSame(0, $this->itemCount($held, $imageId));
  }

  #[Test]
  public function exploreIsNoCollectionToAddAnImageTo(): void {
    $token = $this->actor('owner');
    $imageId = $this->uploadImage($token, false);

    self::assertSame(422, $this->change($token, [$imageId], ['add' => ['explore']]));

    self::assertFalse($this->isListed($imageId));
  }
}
