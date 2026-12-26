<?php

declare(strict_types=1);

namespace Unit\Slink\Image\Application\Query\GetPublicImageById;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Query\GetPublicImageById\GetPublicImageByIdHandler;
use Slink\Image\Application\Query\GetPublicImageById\GetPublicImageByIdQuery;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Representation\Processor\ImageProcessor;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-1711')]
final class GetPublicImageByIdHandlerTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  private ImageRepositoryInterface&Stub $repository;

  public function setUp(): void {
    parent::setUp();

    $this->repository = $this->createStub(ImageRepositoryInterface::class);
  }

  private function image(string $id, bool $isPublic): ImageView&Stub {
    $image = $this->createStub(ImageView::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $image->method('getAttributes')->willReturn(ImageAttributes::create($id, 'description', !$isPublic));
    $image->method('getUuid')->willReturn($id);

    return $image;
  }

  private function handler(ImageProcessor $processor, bool $isPublic): GetPublicImageByIdHandler {
    return self::assembled(
      GetPublicImageByIdHandler::class,
      $this->repository,
      $processor,
      $this->visibilityAnswering($isPublic),
    );
  }

  #[Test]
  public function itReturnsPublicImage(): void {
    $imageId = 'public-image';
    $this->repository->method('oneById')->willReturnMap([
      [$imageId, $this->image($imageId, true)],
    ]);

    $processor = $this->createMock(ImageProcessor::class);
    $processor
      ->expects($this->once())
      ->method('one')
      ->willReturn(Item::fromPayload('image', ['id' => $imageId]));

    $result = $this->handler($processor, true)(new GetPublicImageByIdQuery($imageId));

    $this->assertInstanceOf(Item::class, $result);
  }

  #[Test]
  public function itThrowsNotFoundForNonPublicImage(): void {
    $imageId = 'private-image';
    $this->repository->method('oneById')->willReturnMap([
      [$imageId, $this->image($imageId, false)],
    ]);

    $processor = $this->createMock(ImageProcessor::class);
    $processor->expects($this->never())->method('one');

    $handler = $this->handler($processor, false);

    $this->expectException(NotFoundException::class);

    $handler(new GetPublicImageByIdQuery($imageId));
  }
}
