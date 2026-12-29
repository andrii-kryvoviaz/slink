<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\ChangeTags;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Batch\RefusedException;
use Slink\Media\Application\Command\ChangeTags\ChangeTagsCommand;
use Slink\Media\Application\Command\ChangeTags\ChangeTagsOperation;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Enum\TagAccess;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ChangeTagsOperationTest extends TestCase {
  private const IMAGE_ID = '11111111-1111-1111-1111-111111111111';
  private const TAG_ID_1 = '33333333-3333-3333-3333-333333333333';
  private const TAG_ID_2 = '44444444-4444-4444-4444-444444444444';
  private const FOREIGN_TAG_ID = '99999999-9999-9999-9999-999999999999';

  /**
   * @throws Exception
   */
  #[Test]
  public function itRemovesAndAddsTheTagsTheUserMayUse(): void {
    $image = $this->createMock(Media::class);
    $image->expects($this->once())->method('changeTags')->with(
      [ID::fromString(self::TAG_ID_1)],
      [ID::fromString(self::TAG_ID_2)],
    );

    $this->operation()->apply(
      [self::IMAGE_ID => $image],
      new ChangeTagsCommand([self::IMAGE_ID], add: [self::TAG_ID_2], remove: [self::TAG_ID_1]),
    );
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itIgnoresATagToRemoveTheUserMayNotUse(): void {
    $image = $this->createMock(Media::class);
    $image->expects($this->once())->method('changeTags')->with([ID::fromString(self::TAG_ID_1)], []);

    $this->operation()->apply(
      [self::IMAGE_ID => $image],
      new ChangeTagsCommand([self::IMAGE_ID], remove: [self::FOREIGN_TAG_ID, self::TAG_ID_1]),
    );
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itRefusesTheWholeRequestOverATagToAddTheUserMayNotUse(): void {
    $image = $this->createMock(Media::class);
    $image->expects($this->never())->method('changeTags');

    try {
      $this->operation()->apply(
        [self::IMAGE_ID => $image],
        new ChangeTagsCommand([self::IMAGE_ID], add: [self::TAG_ID_1, self::FOREIGN_TAG_ID]),
      );
      self::fail('The request was not refused.');
    } catch (RefusedException $refusal) {
      self::assertInstanceOf(NotFoundException::class, $refusal->cause);
    }
  }

  /**
   * @throws Exception
   */
  private function operation(): ChangeTagsOperation {
    $tags = $this->createStub(TagRepositoryInterface::class);
    $tags->method('findByIds')->willReturnCallback(fn (array $ids): array => array_map($this->tag(...), $ids));

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute, mixed $subject): bool => $attribute === TagAccess::Use
        && $subject instanceof TagView
        && $subject->getUuid() !== self::FOREIGN_TAG_ID,
    );

    return new ChangeTagsOperation($tags, $access);
  }

  /**
   * @throws Exception
   */
  private function tag(string $id): TagView {
    $tag = $this->createStub(TagView::class);
    $tag->method('getUuid')->willReturn($id);

    return $tag;
  }
}
