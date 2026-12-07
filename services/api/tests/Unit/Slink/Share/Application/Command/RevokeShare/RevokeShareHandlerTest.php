<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Application\Command\RevokeShare;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Share\Application\Command\RevokeShare\RevokeShareCommand;
use Slink\Share\Application\Command\RevokeShare\RevokeShareHandler;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Event\ShareWasRevoked;
use Slink\Share\Domain\Exception\ShareAccessDeniedException;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Domain\ValueObject\ShareableReference;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class RevokeShareHandlerTest extends TestCase {
  private ?Share $stored = null;

  #[Test]
  public function itRevokesWhenUserCanEditShare(): void {
    $share = $this->createShare();

    $this->handler($share, ShareAccess::Edit)(new RevokeShareCommand($share->getId()));

    $this->assertSame($share, $this->stored);
    $events = $share->releaseEvents();
    $this->assertCount(1, $events);
    $this->assertInstanceOf(ShareWasRevoked::class, $events[0]);
  }

  #[Test]
  public function itDeniesUserWithoutEditAccess(): void {
    $share = $this->createShare();

    try {
      $this->handler($share, null)(new RevokeShareCommand($share->getId()));
      $this->fail('Revoke without edit access must be denied.');
    } catch (ShareAccessDeniedException) {
    }

    $this->assertNull($this->stored);
    $this->assertCount(0, $share->releaseEvents());
  }

  #[Test]
  public function itThrowsNotFoundWhenShareMissing(): void {
    $store = $this->createStub(ShareStoreRepositoryInterface::class);
    $store->method('get')->willThrowException(new NotFoundException());
    $access = $this->createMock(AuthorizationCheckerInterface::class);
    $access->expects($this->never())->method('isGranted');

    $this->expectException(NotFoundException::class);

    (new RevokeShareHandler($store, $access))(new RevokeShareCommand(ID::generate()->toString()));
  }

  #[Test]
  public function itRevokesAShareHydratedFromItsView(): void {
    $share = Share::fromView($this->createView(), null);

    $this->handler($share, ShareAccess::Edit)(new RevokeShareCommand($share->getId()));

    $this->assertSame($share, $this->stored);
    $events = $share->releaseEvents();
    $this->assertCount(1, $events);
    $this->assertInstanceOf(ShareWasRevoked::class, $events[0]);
  }

  private function handler(Share $share, ?ShareAccess $granted): RevokeShareHandler {
    $store = $this->createStub(ShareStoreRepositoryInterface::class);
    $store->method('get')->willReturn($share);
    $store->method('store')->willReturnCallback(function (Share $stored): void {
      $this->stored = $stored;
    });

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      fn(mixed $attribute, mixed $subject): bool => $granted !== null && $attribute === $granted && $subject === $share,
    );

    return new RevokeShareHandler($store, $access);
  }

  private function createView(): ShareView {
    return new ShareView(
      ID::generate()->toString(),
      ShareableReference::forImage(ID::generate()),
      '/image/test.jpg',
      DateTime::now(),
    );
  }

  private function createShare(): Share {
    $shareable = ShareableReference::forImage(ID::generate());
    $share = Share::create(
      ID::generate(),
      $shareable,
      TargetPath::fromString('/image/test.jpg'),
      DateTime::now(),
      ShareContext::for($shareable),
    );
    $share->releaseEvents();

    return $share;
  }
}
