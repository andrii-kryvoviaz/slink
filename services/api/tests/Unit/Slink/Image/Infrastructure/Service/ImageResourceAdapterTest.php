<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Image\Infrastructure\Service\ImageResourceAdapter;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1216')]
final class ImageResourceAdapterTest extends TestCase {
  #[Test]
  public function theCardOfAnImageLinksToItsPage(): void {
    $id = ID::generate()->toString();
    $image = new ImageView(
      $id,
      new ResourceView($id, ResourceType::Image, null, 0, DateTime::fromString('2021-02-03 04:05:06')),
      ImageAttributes::create('stored.png', 'Stored', true),
    );
    $images = $this->createStub(ImageRepositoryInterface::class);
    $images->method('findByIds')->willReturn([$image]);

    self::assertSame([
      $id => [
        'title' => 'stored.png',
        'cover' => '/image/stored.png',
        'link' => '/info/' . $id,
      ],
    ], new ImageResourceAdapter($images, $this->createStub(ImageStoreRepositoryInterface::class))->resolve([$id]));
  }
}
