<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Infrastructure\EventConsumer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Image\Domain\Event\ImageWasDeleted;
use Slink\Share\Domain\Enum\ShareableType;
use Slink\Share\Domain\Event\ShareWasRevoked;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Domain\ValueObject\ShareableReference;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Infrastructure\EventConsumer\ShareRevoker;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class ShareRevokerTest extends TestCase {
  /** @var array<string, Share> */
  private array $shares = [];

  /** @var list<Share> */
  private array $stored = [];

  #[Test]
  public function itRevokesImageSharesThroughTheStore(): void {
    $shareable = ShareableReference::forImage(ID::generate());
    $first = $this->createShare($shareable);
    $second = $this->createShare($shareable);

    $this->revoker($shareable, ShareableType::Image, [$first, $second])
      ->handleImageWasDeleted(new ImageWasDeleted(ID::fromString($shareable->getShareableId()), false));

    $this->assertSame([$first, $second], $this->stored);
    $this->assertRevoked($first);
    $this->assertRevoked($second);
  }

  #[Test]
  public function itRevokesCollectionSharesThroughTheStore(): void {
    $shareable = ShareableReference::forCollection(ID::generate());
    $share = $this->createShare($shareable);

    $this->revoker($shareable, ShareableType::Collection, [$share])
      ->handleCollectionWasDeleted(new CollectionWasDeleted(ID::fromString($shareable->getShareableId()), DateTime::now()));

    $this->assertSame([$share], $this->stored);
    $this->assertRevoked($share);
  }

  #[Test]
  public function itSkipsSharesThatNoLongerExist(): void {
    $shareable = ShareableReference::forImage(ID::generate());
    $existing = $this->createShare($shareable);
    $missingId = ID::generate()->toString();
    $missing = $this->createStub(Share::class);
    $missing->method('aggregateRootVersion')->willReturn(0);
    $this->shares[$missingId] = $missing;

    $this->revoker($shareable, ShareableType::Image, [$existing], [$missingId])
      ->handleImageWasDeleted(new ImageWasDeleted(ID::fromString($shareable->getShareableId()), false));

    $this->assertSame([$existing], $this->stored);
    $this->assertRevoked($existing);
  }

  /**
   * @param list<Share> $shares
   * @param list<string> $missingIds
   */
  private function revoker(ShareableReference $shareable, ShareableType $type, array $shares, array $missingIds = []): ShareRevoker {
    $views = [];

    foreach ([...array_map(fn(Share $share): string => $share->getId(), $shares), ...$missingIds] as $id) {
      $views[] = new ShareView($id, $shareable, '/image/test.jpg', DateTime::now());
    }

    $repository = $this->createStub(ShareRepositoryInterface::class);
    $repository->method('findAllByShareable')->willReturnCallback(
      fn(string $id, ShareableType $requested): array => $id === $shareable->getShareableId() && $requested === $type ? $views : [],
    );

    $store = $this->createStub(ShareStoreRepositoryInterface::class);
    $store->method('get')->willReturnCallback(fn(ID $id): Share => $this->shares[$id->toString()]);
    $store->method('store')->willReturnCallback(function (Share $share): void {
      $this->stored[] = $share;
    });

    return new ShareRevoker($store, $repository);
  }

  private function createShare(ShareableReference $shareable): Share {
    $share = Share::create(
      ID::generate(),
      $shareable,
      TargetPath::fromString('/image/test.jpg'),
      DateTime::now(),
      ShareContext::for($shareable),
    );
    $share->releaseEvents();
    $this->shares[$share->getId()] = $share;

    return $share;
  }

  private function assertRevoked(Share $share): void {
    $events = $share->releaseEvents();
    $this->assertCount(1, $events);
    $this->assertInstanceOf(ShareWasRevoked::class, $events[0]);
  }
}
