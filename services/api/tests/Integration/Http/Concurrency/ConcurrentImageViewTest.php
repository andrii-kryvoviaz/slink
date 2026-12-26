<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Image\Application\Command\AddImageViewCount\AddImageViewCountCommand;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\User\Domain\Enum\UserStatus;
use Tests\Integration\Http\DrivesExplore;

#[Group('sc-1203')]
#[Group('sc-1215')]
#[Group('sc-1222')]
#[Group('sc-1713')]
final class ConcurrentImageViewTest extends ConcurrentRequestTestCase {
  use DrivesExplore;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $adminToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->adminToken = $this->bootAdmin();
    $this->ownerId = $this->createUser('view-owner@local.test', 'viewowner', self::PASSWORD);
    $this->createUser('view-non-owner@local.test', 'viewnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('viewowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('viewnonowner', self::PASSWORD);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function contentRoutes(): iterable {
    yield 'image' => ['image'];
    yield 'public image' => ['public'];
    yield 'collection item' => ['collection'];
  }

  /**
   * @return iterable<string, array{string, string, bool, string}>
   */
  public static function imageWrites(): iterable {
    yield 'edit' => ['edit', 'edited caption', true, 'resource_updated'];
    yield 'hide' => ['hide', 'edited caption', false, 'resource_removed'];
  }

  private function publishedImage(): string {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $this->consumeOne();

    return $imageId;
  }

  private function contentPath(string $route, string $imageId): string {
    return match ($route) {
      'image' => $this->publishedShareOf($imageId),
      'public' => \sprintf('/api/image/public/%s.png', $imageId),
      'collection' => \sprintf(
        '/api/image/collection/%s/items/%s.png',
        $this->sharedCollectionHolding($imageId),
        $imageId,
      ),
      default => self::fail('Unknown route ' . $route),
    };
  }

  private function publishedShareOf(string $imageId): string {
    $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $imageId));

    return \sprintf('/api/image/%s.png', $imageId);
  }

  private function sharedCollectionHolding(string $imageId): string {
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    return $collectionId;
  }

  private function views(string $imageId): int {
    return (int) $this->resourceColumn($imageId, 'views');
  }

  private function countViewFromAnotherKernel(string $imageId): void {
    /** @var CommandBusInterface $commandBus */
    $commandBus = $this->independentContainer()->get(CommandBusInterface::class);
    $commandBus->handle(new AddImageViewCountCommand($imageId));
  }

  private function storedBytesAt(string $path): string {
    self::assertSame(200, $this->apiRequest('GET', $path, $this->ownerToken));

    return $this->responseBytes();
  }

  private function caption(string $imageId): void {
    self::assertContains($this->sendJson('PATCH', '/api/image/' . $imageId, $this->ownerToken, ['description' => 'edited caption']), [200, 204]);
    $this->consumeOne();
  }

  private function viewFromAnotherKernel(string $imageId): void {
    $view = $this->requestFromAnotherKernel('GET', '/api/image/public/' . $imageId . '.png', $this->nonOwnerToken);

    self::assertSame(200, $view['status']);
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function overlappingViewersAllGetTheStoredBytesAndEveryViewCounts(string $route): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $path = $this->contentPath($route, $imageId);
    $storedBytes = $this->storedBytesAt($path);
    $overlapping = null;

    $this->beforeTheNextViewCount(function () use (&$overlapping, $path): void {
      $overlapping = $this->requestFromAnotherKernel('GET', $path, $this->nonOwnerToken);
    });

    self::assertSame(200, $this->apiRequest('GET', $path, $this->nonOwnerToken));
    self::assertSame($storedBytes, $this->responseBytes());
    self::assertIsArray($overlapping);
    self::assertSame(200, $overlapping['status']);
    self::assertSame($storedBytes, $overlapping['body']);
    self::assertSame(2, $this->views($imageId));
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function aViewOfAnImageDeletedAfterItsBytesWereBuiltAnswersThoseBytesAndWritesNothing(string $route): void {
    $imageId = $this->publishedImage();
    $path = $this->contentPath($route, $imageId);
    $storedBytes = $this->storedBytesAt($path);

    $this->beforeTheNextViewCount(function () use ($imageId): void {
      $deletion = $this->requestFromAnotherKernel('DELETE', '/api/image/' . $imageId, $this->ownerToken);
      self::assertContains($deletion['status'], [200, 204]);
    });

    self::assertSame(200, $this->apiRequest('GET', $path, $this->nonOwnerToken));
    self::assertSame($storedBytes, $this->responseBytes());
    self::assertSame(0, $this->countRowsByColumn('image', 'uuid', $imageId));
    self::assertSame(1, $this->pending());
  }

  #[Test]
  public function aCountedViewLeavesTheVersionAndUpdatedAtAndEnqueuesNothing(): void {
    $imageId = $this->publishedImage();
    $this->sendJson('PATCH', '/api/image/' . $imageId, $this->ownerToken, ['description' => 'edited']);
    $this->consumeOne();
    $before = [$this->imageColumn($imageId, 'version'), $this->imageColumn($imageId, 'updated_at')];

    self::assertSame(200, $this->apiRequest('GET', '/api/image/public/' . $imageId . '.png', $this->nonOwnerToken));

    self::assertSame(1, $this->views($imageId));
    self::assertSame($before, [$this->imageColumn($imageId, 'version'), $this->imageColumn($imageId, 'updated_at')]);
    self::assertSame(0, $this->pending());
  }

  #[Test]
  #[DataProvider('imageWrites')]
  public function aWriteThatLoadedTheImageBeforeAViewIsStoredAndTheViewStays(
    string $write,
    string $description,
    bool $public,
    string $feedEvent,
  ): void {
    $imageId = $this->publishedImage();

    if ($write === 'hide') {
      $this->caption($imageId);
    }

    $this->beforeTheNextFlush(function () use ($imageId): void {
      $this->viewFromAnotherKernel($imageId);
    });

    self::assertContains(match ($write) {
      'edit' => $this->sendJson('PATCH', '/api/image/' . $imageId, $this->ownerToken, ['description' => 'edited caption']),
      'hide' => $this->sendJson('DELETE', '/api/feeds/explore/items', $this->ownerToken, ['resourceIds' => [$imageId]]),
      default => self::fail('Unknown write ' . $write),
    }, [200, 204]);

    self::assertSame($description, $this->imageColumn($imageId, 'description'));
    self::assertSame($public, \in_array($imageId, $this->explored(), true));
    self::assertSame(1, $this->views($imageId));
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished($feedEvent, $imageId);
  }

  #[Test]
  public function aDeleteThatLoadedTheImageBeforeAViewStillRemovesTheRowOnce(): void {
    $imageId = $this->publishedImage();

    $this->beforeTheNextFlush(function () use ($imageId): void {
      $this->countViewFromAnotherKernel($imageId);
    });

    self::assertContains($this->apiRequest('DELETE', '/api/image/' . $imageId, $this->ownerToken), [200, 204]);

    self::assertSame(0, $this->countRowsByColumn('image', 'uuid', $imageId));
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('resource_removed', $imageId);
  }

  #[Test]
  public function aPurgeDeletesEveryImageOfTheUserWhenAViewLandsBeforeItsFlush(): void {
    $viewedImageId = $this->uploadImage($this->ownerToken, true);
    $this->uploadImage($this->ownerToken, false);

    $this->beforeTheNextFlush(function () use ($viewedImageId): void {
      $this->countViewFromAnotherKernel($viewedImageId);
    });

    self::assertSame(204, $this->apiRequest('DELETE', '/api/user/' . $this->ownerId, $this->adminToken));

    self::assertSame(0, $this->countRowsByColumn('resource', 'user_id', $this->ownerId));
  }

  #[Test]
  public function aPurgeThatLosesOnTheUserRowAnswersConflictRollsBackAndARerunFinishes(): void {
    $imageId = $this->uploadImage($this->ownerToken, false);

    $this->beforeTheNextFlush(function (): void {
      $suspension = $this->requestFromAnotherKernel('PATCH', '/api/user/status', $this->adminToken, [
        'id' => $this->ownerId,
        'status' => UserStatus::Suspended->value,
      ]);
      self::assertSame(200, $suspension['status'], $suspension['body']);
    });

    self::assertSame(409, $this->apiRequest('DELETE', '/api/user/' . $this->ownerId, $this->adminToken));
    self::assertSame(1, $this->countRowsByColumn('image', 'uuid', $imageId));
    self::assertSame(1, $this->countRowsByColumn('user', 'uuid', $this->ownerId));

    self::assertSame(204, $this->apiRequest('DELETE', '/api/user/' . $this->ownerId, $this->adminToken));
    self::assertSame(0, $this->countRowsByColumn('resource', 'user_id', $this->ownerId));
  }

  #[Test]
  public function aHideCommittedWhileADeleteIsPendingLeavesExactlyOneRemovedAndTheRowGone(): void {
    $imageId = $this->publishedImage();

    $this->beforeTheNextFlush(function () use ($imageId): void {
      $hide = $this->requestFromAnotherKernel('DELETE', '/api/feeds/explore/items', $this->ownerToken, [
        'resourceIds' => [$imageId],
      ]);
      self::assertContains($hide['status'], [200, 204]);
    });

    self::assertContains($this->apiRequest('DELETE', '/api/image/' . $imageId, $this->ownerToken), [200, 204]);

    self::assertSame(0, $this->countRowsByColumn('image', 'uuid', $imageId));
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('resource_removed', $imageId);
  }

  #[Test]
  public function aViewCountUpdateThatFailsStillFailsTheRequest(): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $connection = $this->connection();
    $connection->executeStatement(
      "CREATE TRIGGER fail_view_count BEFORE UPDATE OF views ON resource BEGIN SELECT RAISE(ABORT, 'injected view count failure'); END",
    );

    try {
      $status = $this->apiRequest('GET', '/api/image/public/' . $imageId . '.png', $this->nonOwnerToken);
    } finally {
      $connection->executeStatement('DROP TRIGGER fail_view_count');
    }

    self::assertSame(500, $status);
    self::assertSame(0, $this->views($imageId));
  }
}
