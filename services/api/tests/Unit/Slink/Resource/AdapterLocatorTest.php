<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceType;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Tests\Support\ResourceSeams;

#[Group('sc-1216')]
final class AdapterLocatorTest extends TestCase {
  use ResourceSeams;

  #[Test]
  public function aNewTypeWithAnAdapterHasExactlyTheCapabilitiesItsClassDeclares(): void {
    $note = $this->createStub(self::domain('Commentable'))::class;
    $locator = $this->locatorWithAdapterFor($note);

    self::assertTrue(self::supports($locator, ResourceType::Video, self::domain('Commentable')));
    self::assertFalse(self::supports($locator, ResourceType::Video, self::domain('Shareable')));
    self::assertFalse(self::supports($locator, ResourceType::Video, self::domain('Bookmarkable')));
    self::assertFalse(self::supports($locator, ResourceType::Video, self::domain('Taggable')));
  }

  private function locatorWithAdapterFor(string $class): object {
    $contract = self::located('ResourceAdapterInterface');
    $adapter = $this->createStub($contract);

    foreach (new \ReflectionClass($contract)->getMethods() as $method) {
      if ($method->isStatic()) {
        continue;
      }

      $returned = (string) $method->getReturnType();

      if ($returned === ResourceType::class) {
        $adapter->method($method->getName())->willReturn(ResourceType::Video);
      }

      if ($returned === 'string') {
        $adapter->method($method->getName())->willReturn($class);
      }
    }

    $locator = self::located('ResourceAdapterLocator');

    return new $locator(new ServiceLocator([ResourceType::Video->value => static fn (): object => $adapter]));
  }
}
