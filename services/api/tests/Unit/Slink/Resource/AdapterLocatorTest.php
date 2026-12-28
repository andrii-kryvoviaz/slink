<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Domain\Taggable;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[Group('sc-1216')]
final class AdapterLocatorTest extends TestCase {
  #[Test]
  public function aNewTypeWithAnAdapterHasExactlyTheCapabilitiesItsClassDeclares(): void {
    $note = $this->createStub(Commentable::class)::class;
    $locator = $this->locatorWithAdapterFor($note);

    self::assertTrue($locator->supports(ResourceType::Video, Commentable::class));
    self::assertFalse($locator->supports(ResourceType::Video, Shareable::class));
    self::assertFalse($locator->supports(ResourceType::Video, Bookmarkable::class));
    self::assertFalse($locator->supports(ResourceType::Video, Taggable::class));
  }

  /**
   * @param class-string $class
   */
  private function locatorWithAdapterFor(string $class): ResourceAdapterLocator {
    $adapter = $this->createStub(ResourceAdapterInterface::class);
    $adapter->method('resourceClass')->willReturn($class);

    return new ResourceAdapterLocator(new ServiceLocator([ResourceType::Video->value => static fn (): ResourceAdapterInterface => $adapter]));
  }
}
