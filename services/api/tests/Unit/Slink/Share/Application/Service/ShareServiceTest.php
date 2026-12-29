<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Application\Service\ShareService;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\Service\ShareFeatureHandlerInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Share\Infrastructure\ReadModel\View\ShortUrlView;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class ShareServiceTest extends TestCase {
  private const string ORIGIN = 'https://example.com';

  private function createSupportingHandler(): ShareFeatureHandlerInterface {
    $handler = $this->createStub(ShareFeatureHandlerInterface::class);
    $handler->method('supports')->willReturn(true);
    $handler->method('enhance')->willReturnArgument(0);

    return $handler;
  }

  private function adapters(): ShareAdapterLocator {
    return new ShareAdapterLocator(new ServiceLocator([
      ResourceType::Image->value => fn() => $this->adapter('i'),
      ResourceType::Collection->value => fn() => $this->adapter('c'),
    ]));
  }

  private function adapter(string $prefix): ShareableMetaProviderInterface {
    $adapter = $this->createStub(ShareableMetaProviderInterface::class);
    $adapter->method('prefix')->willReturn($prefix);

    return $adapter;
  }

  #[Test]
  public function itBuildsContextWithFeatureHandlers(): void {
    $handler1 = $this->createStub(ShareFeatureHandlerInterface::class);
    $handler1->method('supports')->willReturn(true);
    $handler1->method('enhance')->willReturnCallback(
      fn(ShareContext $ctx) => $ctx->withShortUrl(ID::generate(), 'abc123')
    );

    $service = new ShareService(self::ORIGIN, [$handler1], $this->adapters());

    $context = $service->buildContext();

    $this->assertTrue($context->hasShortUrl());
    $this->assertEquals('abc123', $context->getShortCode());
  }

  #[Test]
  public function itSkipsUnsupportedFeatureHandlers(): void {
    $handler1 = $this->createMock(ShareFeatureHandlerInterface::class);
    $handler1->method('supports')->willReturn(false);
    $handler1->expects($this->never())->method('enhance');

    $service = new ShareService(self::ORIGIN, [$handler1], $this->adapters());

    $context = $service->buildContext();

    $this->assertFalse($context->hasShortUrl());
  }

  #[Test]
  public function itResolvesUrlWithShortCodeForShareView(): void {
    $shortUrlView = $this->createStub(ShortUrlView::class);
    $shortUrlView->method('getShortCode')->willReturn('xyz789');

    $shareView = $this->createStub(ShareView::class);
    $shareView->method('getShortUrl')->willReturn($shortUrlView);
    $shareView->method('getResourceType')->willReturn(ResourceType::Image);
    $shareView->method('getTargetPath')->willReturn('/image/test.jpg');

    $service = new ShareService(self::ORIGIN, [$this->createSupportingHandler()], $this->adapters());

    $url = $service->resolveUrl($shareView);

    $this->assertEquals('https://example.com/i/xyz789', $url);
  }

  #[Test]
  public function itResolvesUrlWithShortCodeForShare(): void {
    $share = $this->createStub(Share::class);
    $share->method('getShortCode')->willReturn('col123');
    $share->method('getResourceType')->willReturn(ResourceType::Collection);
    $share->method('getTargetPath')->willReturn(TargetPath::fromString('/collection/test'));

    $service = new ShareService(self::ORIGIN, [$this->createSupportingHandler()], $this->adapters());

    $url = $service->resolveUrl($share);

    $this->assertEquals('https://example.com/c/col123', $url);
  }

  #[Test]
  public function itResolvesUrlWithTargetUrlWhenNoShortCode(): void {
    $shareView = $this->createStub(ShareView::class);
    $shareView->method('getShortUrl')->willReturn(null);
    $shareView->method('getResourceType')->willReturn(ResourceType::Image);
    $shareView->method('getTargetPath')->willReturn('/image/test.jpg');

    $service = new ShareService(self::ORIGIN, [], $this->adapters());

    $url = $service->resolveUrl($shareView);

    $this->assertEquals('https://example.com/image/test.jpg', $url);
  }
}
