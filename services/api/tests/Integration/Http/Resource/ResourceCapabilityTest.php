<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Enum\ResourceType;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ResourceSeams;

#[Group('sc-1216')]
final class ResourceCapabilityTest extends HttpTestCase {
  use ResourceSeams;

  #[Test]
  #[TestWith([ResourceType::Image, 'Commentable', true])]
  #[TestWith([ResourceType::Image, 'Bookmarkable', true])]
  #[TestWith([ResourceType::Image, 'Taggable', true])]
  #[TestWith([ResourceType::Image, 'Shareable', true])]
  #[TestWith([ResourceType::Collection, 'Shareable', true])]
  #[TestWith([ResourceType::Collection, 'Commentable', false])]
  #[TestWith([ResourceType::Collection, 'Bookmarkable', false])]
  #[TestWith([ResourceType::Collection, 'Taggable', false])]
  public function aTypeAnswersWhetherItSupportsACapability(ResourceType $type, string $capability, bool $supported): void {
    self::assertSame($supported, self::supports($this->locator(), $type, self::domain($capability)));
  }

  #[Test]
  public function aTypeWithoutAnAdapterIsALogicError(): void {
    $locator = $this->locator();
    $capability = self::domain('Commentable');

    $this->expectException(\LogicException::class);

    self::supports($locator, ResourceType::Video, $capability);
  }

  private function locator(): mixed {
    return static::getContainer()->get(self::located('ResourceAdapterLocator'));
  }
}
