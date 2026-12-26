<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Finder\Finder;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesGroups;
use Tests\Integration\Http\Feed\DrivesListing;

final class ConcurrentDeletionTest extends ConcurrentRequestTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesGroups;
  use DrivesListing;

  private string $ownerToken = '';
  private string $readerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('deletion-race-owner@local.test', 'deletionraceowner', self::PASSWORD);
    $this->createUser('deletion-race-reader@local.test', 'deletionracereader', self::PASSWORD);
    $this->ownerToken = $this->login('deletionraceowner', self::PASSWORD);
    $this->readerToken = $this->login('deletionracereader', self::PASSWORD);
  }

  /**
   * @param array<string, mixed>|null $body
   */
  private function deletedBeforeTheFlush(string $path, ?array $body = null, string $method = 'DELETE'): void {
    $this->beforeTheNextFlush(function () use ($path, $body, $method): void {
      $deletion = $this->requestFromAnotherKernel($method, $path, $this->ownerToken, $body);

      self::assertContains($deletion['status'], self::SUCCESS, $deletion['body']);
    });
  }

  private function assertNotFound(int $status): void {
    self::assertSame(404, $status, (string) $this->client->getResponse()->getContent());
  }

  private function rowsIn(string $table): int {
    return (int) $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $table));
  }

  /**
   * @return list<string>
   */
  private function storedFiles(): array {
    if (!\is_dir(self::$storage)) {
      return [];
    }

    $names = [];

    foreach (Finder::create()->files()->in(self::$storage) as $file) {
      $names[] = $file->getFilename();
    }

    \sort($names);

    return $names;
  }

  /**
   * @param array<string, string> $body
   */
  #[Test]
  #[TestWith(['comments', ['content' => 'late words'], 'comment'])]
  #[TestWith(['bookmark', [], 'bookmark'])]
  public function actingOnAnImageThatIsDeletedMeanwhileIsNotFound(string $action, array $body, string $table): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $this->deletedBeforeTheFlush('/api/media/' . $imageId, ['preserveOnDisk' => false]);

    $this->assertNotFound($this->sendJson('POST', \sprintf('/api/media/%s/%s', $imageId, $action), $this->readerToken, $body));

    self::assertSame(0, $this->rowsIn($table));
  }

  #[Test]
  #[TestWith(['collection'])]
  #[TestWith(['explore'])]
  public function addingAnImageThatIsDeletedMeanwhileFailsForThatImageOnly(string $feed): void {
    $feedId = ['collection' => $this->createCollection($this->ownerToken), 'explore' => 'explore'][$feed];
    $kept = $this->uploadImage($this->ownerToken, false);
    $deleted = $this->uploadImage($this->ownerToken, false);
    $this->deletedBeforeTheFlush('/api/media/' . $deleted, ['preserveOnDisk' => false]);

    $status = $this->sendJson('POST', \sprintf('/api/feeds/%s/items', $feedId), $this->ownerToken, ['resourceIds' => [$kept, $deleted]]);
    $body = $this->responseBytes();

    self::assertSame(201, $status, $body);
    self::assertSame(
      ['processed' => [$kept], 'failed' => [['id' => $deleted, 'reason' => 'not_found']]],
      \json_decode($body, true, 512, JSON_THROW_ON_ERROR),
    );
    self::assertSame(1, $this->rowsIn('item'));
  }

  #[Test]
  public function addingToACollectionThatIsDeletedMeanwhileIsNotFound(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->deletedBeforeTheFlush('/api/collections/' . $collectionId);

    $this->assertNotFound($this->sendJson('POST', \sprintf('/api/feeds/%s/items', $collectionId), $this->ownerToken, ['resourceIds' => [$imageId]]));

    self::assertSame(0, $this->rowsIn('item'));
  }

  #[Test]
  public function addingToAGroupThatIsDissolvedMeanwhileIsNotFound(): void {
    $this->fillCollection();
    $group = $this->grouped('Trip', 'd', 'c');
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->deletedBeforeTheFlush(\sprintf('/api/feeds/%s/ungroup', $group), method: 'POST');

    $this->assertNotFound($this->sendJson('POST', \sprintf('/api/feeds/%s/items', $group), $this->ownerToken, ['resourceIds' => [$imageId]]));

    self::assertSame(['e', 'd', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  public function uploadingIntoACollectionThatIsDeletedMeanwhileIsNotFoundAndKeepsNothing(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $files = $this->storedFiles();
    $this->deletedBeforeTheFlush('/api/collections/' . $collectionId);

    $this->entityManager()->clear();
    $this->client->request(
      'POST',
      '/api/media',
      ['collectionIds' => [$collectionId]],
      ['image' => $this->sampleImage()],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );

    $this->assertNotFound($this->client->getResponse()->getStatusCode());
    self::assertSame(0, $this->rowsIn('media'));
    self::assertSame(0, $this->rowsIn('resource'));
    self::assertSame($files, $this->storedFiles());
  }
}
