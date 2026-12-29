<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Domain\Taggable;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class CapabilitySourceTest extends HttpTestCase {
  private const array capabilities = [Commentable::class, Bookmarkable::class, Taggable::class, Shareable::class];

  #[Test]
  public function theLoadedObjectCarriesTheCapabilitiesItsTypeDeclares(): void {
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $token = $this->login('owneruser', self::PASSWORD);
    $ids = [
      ResourceType::Image->value => $this->uploadImage($token, true),
      ResourceType::Collection->value => $this->createCollection($token),
    ];

    /** @var ResourceAdapterLocator $adapters */
    $adapters = static::getContainer()->get(ResourceAdapterLocator::class);

    foreach ($ids as $value => $id) {
      $type = ResourceType::from($value);
      $subject = $adapters->get($type)->load(ID::fromString($id));

      self::assertSame($id, $subject->resource()->id()->toString());

      foreach (self::capabilities as $capability) {
        self::assertSame($adapters->supports($type, $capability), $subject instanceof $capability, $value . ' ' . $capability);
      }
    }
  }
}
