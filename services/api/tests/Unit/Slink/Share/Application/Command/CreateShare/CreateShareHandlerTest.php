<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Application\Command\CreateShare;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Image;
use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Application\Command\CreateShare\CreateShareCommand;
use Slink\Share\Application\Command\CreateShare\CreateShareHandler;
use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Domain\Event\ShortUrlWasRegenerated;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Domain\ValueObject\ShareParams;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class CreateShareHandlerTest extends TestCase {
  private ShareStoreRepositoryInterface&MockObject $shareStore;
  private ShareServiceInterface&Stub $shareService;
  private AuthorizationCheckerInterface&Stub $access;
  private ResourceRepositoryInterface&Stub $resources;
  private ID $resourceId;
  private CreateShareHandler $handler;

  protected function setUp(): void {
    parent::setUp();

    $this->shareStore = $this->createMock(ShareStoreRepositoryInterface::class);
    $this->shareService = $this->createStub(ShareServiceInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->access->method('isGranted')->willReturn(true);
    $this->resourceId = ID::generate();

    $resource = $this->createStub(ResourceView::class);
    $resource->method('getType')->willReturn(ResourceType::Image);
    $resource->method('toResource')->willReturn(Resource::create(ID::generate(), ResourceType::Image, null, DateTime::now()));
    $this->resources = $this->createStub(ResourceRepositoryInterface::class);
    $this->resources->method('findById')->willReturn($resource);

    $this->handler = $this->handlerWith($this->access);
  }

  #[Test]
  public function itCreatesNewShareWhenNoneExists(): void {
    $targetPath = TargetPath::fromString('/image/file.jpg');
    $context = (new ShareContext())->withShortUrl(ID::generate(), 'NEWCODE12');

    $this->shareService->method('buildContext')->willReturn($context);
    $this->shareStore->method('findByTargetPath')->willReturn(null);
    $this->shareStore->expects($this->once())->method('store');

    $result = ($this->handler)(new CreateShareCommand(ShareParams::withTargetPath($this->resourceId, $targetPath)));

    $this->assertTrue($result->wasCreated());
  }

  #[Test]
  public function itThrowsNotFoundWhenCreateIsNotGranted(): void {
    $targetPath = TargetPath::fromString('/image/file.jpg');

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);
    $handler = $this->handlerWith($access);

    $this->shareStore->expects($this->never())->method('store');
    $this->expectException(NotFoundException::class);

    $handler(new CreateShareCommand(ShareParams::withTargetPath($this->resourceId, $targetPath)));
  }

  #[Test]
  public function itRegeneratesShortUrlWhenExistingShareHasStaleCodeAndIsUnpublished(): void {
    $targetPath = TargetPath::fromString('/image/file.jpg');
    $candidateLong = 'NEWLONGERCODE';

    $share = $this->existingShareWithShortCode($targetPath, 'OLDSHORT');
    $context = (new ShareContext())->withShortUrl(ID::generate(), $candidateLong);

    $this->shareService->method('buildContext')->willReturn($context);
    $this->shareStore->method('findByTargetPath')->willReturn($share);
    $this->shareStore->expects($this->once())->method('store')->with($share);

    $result = ($this->handler)(new CreateShareCommand(ShareParams::withTargetPath($this->resourceId, $targetPath)));

    $events = $share->releaseEvents();
    $regenEvents = array_values(array_filter($events, fn($event): bool => $event instanceof ShortUrlWasRegenerated));

    $this->assertFalse($result->wasCreated());
    $this->assertCount(1, $regenEvents);
    $this->assertSame($candidateLong, $regenEvents[0]->shortCode);
    $this->assertSame($candidateLong, $share->getShortCode());
  }

  #[Test]
  public function itDoesNotRegenerateShortUrlWhenExistingShareIsPublished(): void {
    $targetPath = TargetPath::fromString('/image/file.jpg');

    $share = $this->existingShareWithShortCode($targetPath, 'OLDSHORT');
    $share->publish();
    $share->releaseEvents();

    $context = (new ShareContext())->withShortUrl(ID::generate(), 'NEWLONGERCODE');

    $this->shareService->method('buildContext')->willReturn($context);
    $this->shareStore->method('findByTargetPath')->willReturn($share);
    $this->shareStore->expects($this->once())->method('store')->with($share);

    $result = ($this->handler)(new CreateShareCommand(ShareParams::withTargetPath($this->resourceId, $targetPath)));

    $events = $share->releaseEvents();
    $regenEvents = array_filter($events, fn($event): bool => $event instanceof ShortUrlWasRegenerated);

    $this->assertFalse($result->wasCreated());
    $this->assertCount(0, $regenEvents);
    $this->assertSame('OLDSHORT', $share->getShortCode());
  }

  #[Test]
  public function itDoesNotRegenerateShortUrlWhenExistingCodeAlreadyMatchesConfiguredLength(): void {
    $targetPath = TargetPath::fromString('/image/file.jpg');

    $share = $this->existingShareWithShortCode($targetPath, 'CODE0008');
    $context = (new ShareContext())->withShortUrl(ID::generate(), 'NEWCODE9');

    $this->shareService->method('buildContext')->willReturn($context);
    $this->shareStore->method('findByTargetPath')->willReturn($share);
    $this->shareStore->expects($this->once())->method('store')->with($share);

    ($this->handler)(new CreateShareCommand(ShareParams::withTargetPath($this->resourceId, $targetPath)));

    $events = $share->releaseEvents();
    $regenEvents = array_filter($events, fn($event): bool => $event instanceof ShortUrlWasRegenerated);

    $this->assertCount(0, $regenEvents);
    $this->assertSame('CODE0008', $share->getShortCode());
  }

  #[Test]
  public function itDoesNotRegenerateWhenUrlShorteningIsDisabledOnContext(): void {
    $targetPath = TargetPath::fromString('/image/file.jpg');

    $share = $this->existingShareWithShortCode($targetPath, 'OLDSHORT');

    $this->shareService->method('buildContext')->willReturn(new ShareContext());
    $this->shareStore->method('findByTargetPath')->willReturn($share);
    $this->shareStore->expects($this->once())->method('store')->with($share);

    ($this->handler)(new CreateShareCommand(ShareParams::withTargetPath($this->resourceId, $targetPath)));

    $events = $share->releaseEvents();
    $regenEvents = array_filter($events, fn($event): bool => $event instanceof ShortUrlWasRegenerated);

    $this->assertCount(0, $regenEvents);
    $this->assertSame('OLDSHORT', $share->getShortCode());
  }

  private function handlerWith(AuthorizationCheckerInterface $access): CreateShareHandler {
    $resourceAdapter = $this->createStub(ResourceAdapterInterface::class);
    $resourceAdapter->method('resourceClass')->willReturn(Image::class);

    return new CreateShareHandler(
      $this->shareStore,
      $this->shareService,
      $access,
      new ShareAdapterLocator([$this->shareAdapter()]),
      new Capability($this->resources, new ResourceAdapterLocator(new ServiceLocator(['image' => fn() => $resourceAdapter]))),
    );
  }

  private function shareAdapter(): ShareableMetaProviderInterface {
    $adapter = $this->createStub(ShareableMetaProviderInterface::class);
    $adapter->method('supports')->willReturn(ResourceType::Image);
    $adapter->method('prefix')->willReturn('i');
    $adapter->method('targetPath')->willReturn(TargetPath::fromString('/image/file.jpg'));
    $adapter->method('autoPublish')->willReturn(false);

    return $adapter;
  }

  private function existingShareWithShortCode(TargetPath $targetPath, string $shortCode): Share {
    $share = Share::create(
      ID::generate(),
      $this->resourceId,
      ResourceType::Image,
      $targetPath,
      DateTime::now(),
      new ShareContext(),
      false,
    );
    $share->addShortUrl(ID::generate(), $shortCode);

    /* sanity check: share was hydrated with the expected short code */
    if ($share->getShortCode() !== $shortCode) {
      throw new \LogicException('Test setup error: short code not applied');
    }

    /* drop ShareWasCreated + ShortUrlWasAdded so test only observes handler-recorded events */
    $share->releaseEvents();

    return $share;
  }
}
