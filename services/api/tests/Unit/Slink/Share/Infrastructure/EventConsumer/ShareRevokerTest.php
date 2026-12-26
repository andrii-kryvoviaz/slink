<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Infrastructure\EventConsumer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Image\Domain\Event\ImageWasDeleted;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Share\Domain\Event\ShareWasRevoked;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Infrastructure\EventConsumer\ShareRevoker;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class ShareRevokerTest extends TestCase {
  /** @var array<string, Share> */
  private array $shares = [];

  /** @var list<Share> */
  private array $stored = [];

  #[Test]
  public function itRevokesImageSharesThroughTheStore(): void {
    $resourceId = ID::generate();
    $first = $this->createShare($resourceId, ResourceType::Image);
    $second = $this->createShare($resourceId, ResourceType::Image);

    $this->revoker($resourceId, ResourceType::Image, [$first, $second])
      ->handleImageWasDeleted(new ImageWasDeleted($resourceId, false));

    $this->assertSame([$first, $second], $this->stored);
    $this->assertRevoked($first);
    $this->assertRevoked($second);
  }

  #[Test]
  public function itRevokesCollectionSharesThroughTheStore(): void {
    $resourceId = ID::generate();
    $share = $this->createShare($resourceId, ResourceType::Collection);

    $this->revoker($resourceId, ResourceType::Collection, [$share])
      ->handleCollectionWasDeleted(new CollectionWasDeleted($resourceId, DateTime::now()));

    $this->assertSame([$share], $this->stored);
    $this->assertRevoked($share);
  }

  #[Test]
  public function itSkipsSharesThatNoLongerExist(): void {
    $resourceId = ID::generate();
    $existing = $this->createShare($resourceId, ResourceType::Image);
    $missingId = ID::generate()->toString();

    $this->revoker($resourceId, ResourceType::Image, [$existing], [$missingId])
      ->handleImageWasDeleted(new ImageWasDeleted($resourceId, false));

    $this->assertSame([$existing], $this->stored);
    $this->assertRevoked($existing);
  }

  /**
   * @param list<Share> $shares
   * @param list<string> $missingIds
   */
  private function revoker(ID $resourceId, ResourceType $type, array $shares, array $missingIds = []): ShareRevoker {
    $views = [];

    foreach ([...array_map(fn(Share $share): string => $share->getId(), $shares), ...$missingIds] as $id) {
      $views[] = new ShareView($id, $this->resourceOf($resourceId, $type), '/image/test.jpg', DateTime::now());
    }

    $repository = $this->createStub(ShareRepositoryInterface::class);
    $repository->method('findAllByShareable')->willReturnCallback(
      fn(string $id): array => $id === $resourceId->toString() ? $views : [],
    );

    $store = $this->createStub(ShareStoreRepositoryInterface::class);
    $store->method('get')->willReturnCallback(fn(ID $id): Share => $this->shares[$id->toString()] ?? throw new NotFoundException());
    $store->method('store')->willReturnCallback(function (Share $share): void {
      $this->stored[] = $share;
    });

    return new ShareRevoker($store, $repository);
  }

  private function createShare(ID $resourceId, ResourceType $type): Share {
    $view = new ShareView(ID::generate()->toString(), $this->resourceOf($resourceId, $type), '/image/test.jpg', DateTime::now());
    $share = Share::fromView($view, null);
    $this->shares[$share->getId()] = $share;

    return $share;
  }

  private function resourceOf(ID $resourceId, ResourceType $type): ResourceView {
    $resource = $this->createStub(ResourceView::class);
    $resource->method('getUuid')->willReturn($resourceId->toString());
    $resource->method('getType')->willReturn($type);

    return $resource;
  }

  private function assertRevoked(Share $share): void {
    $events = $share->releaseEvents();
    $this->assertCount(1, $events);
    $this->assertInstanceOf(ShareWasRevoked::class, $events[0]);
  }
}
