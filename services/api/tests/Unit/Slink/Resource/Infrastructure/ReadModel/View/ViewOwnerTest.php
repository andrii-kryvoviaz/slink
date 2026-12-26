<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource\Infrastructure\ReadModel\View;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Contract\OwnerAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;

#[Group('sc-1216')]
final class ViewOwnerTest extends TestCase {
  #[Test]
  #[TestWith([ResourceType::Image])]
  #[TestWith([ResourceType::Collection])]
  public function aViewIsOwnedByTheOwnerOfItsResourceOnly(ResourceType $type): void {
    $ownerId = ID::generate();
    $owner = $this->createStub(UserView::class);
    $owner->method('getUuid')->willReturn($ownerId->toString());

    $view = $this->view($type, $owner);

    self::assertTrue($view->isOwnedBy($ownerId));
    self::assertFalse($view->isOwnedBy(ID::generate()));
    self::assertFalse($view->isOwnedBy(null));
  }

  #[Test]
  #[TestWith([ResourceType::Image])]
  #[TestWith([ResourceType::Collection])]
  public function aViewOfAResourceWithoutAnOwnerIsOwnedByNobody(ResourceType $type): void {
    $view = $this->view($type, null);

    self::assertFalse($view->isOwnedBy(ID::generate()));
    self::assertFalse($view->isOwnedBy(null));
  }

  private function view(ResourceType $type, ?UserView $owner): OwnerAwareInterface {
    $uuid = ID::generate()->toString();
    $resource = new ResourceView($uuid, $type, $owner, 0, DateTime::fromString('2021-02-03 04:05:06'));

    if ($type === ResourceType::Collection) {
      return new CollectionView($uuid, $resource, 'Stored name', 'Stored description');
    }

    return new ImageView($uuid, $resource, ImageAttributes::create('stored.png', 'Stored', true));
  }
}
