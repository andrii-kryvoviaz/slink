<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Domain\Taggable;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1216')]
final class ResourceCapabilityTest extends HttpTestCase {
  /**
   * @param class-string $capability
   */
  #[Test]
  #[TestWith([ResourceType::Image, Commentable::class, true])]
  #[TestWith([ResourceType::Image, Bookmarkable::class, true])]
  #[TestWith([ResourceType::Image, Taggable::class, true])]
  #[TestWith([ResourceType::Image, Shareable::class, true])]
  #[TestWith([ResourceType::Video, Commentable::class, true])]
  #[TestWith([ResourceType::Video, Bookmarkable::class, true])]
  #[TestWith([ResourceType::Video, Taggable::class, true])]
  #[TestWith([ResourceType::Collection, Shareable::class, true])]
  #[TestWith([ResourceType::Collection, Commentable::class, false])]
  #[TestWith([ResourceType::Collection, Bookmarkable::class, false])]
  #[TestWith([ResourceType::Collection, Taggable::class, false])]
  public function aTypeAnswersWhetherItSupportsACapability(ResourceType $type, string $capability, bool $supported): void {
    self::assertSame($supported, $this->locator()->supports($type, $capability));
  }

  #[Test]
  public function aTypeWithoutAnAdapterIsALogicError(): void {
    $locator = new ResourceAdapterLocator(new ServiceLocator([]));

    $this->expectException(\LogicException::class);

    $locator->supports(ResourceType::Video, Commentable::class);
  }

  private function locator(): ResourceAdapterLocator {
    /** @var ResourceAdapterLocator $locator */
    $locator = static::getContainer()->get(ResourceAdapterLocator::class);

    return $locator;
  }
}
