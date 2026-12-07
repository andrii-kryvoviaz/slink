<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Tag\Application\Command\MoveTag;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Application\Command\MoveTag\MoveTagCommand;
use Slink\Tag\Application\Command\MoveTag\MoveTagHandler;
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Slink\Tag\Domain\Repository\TagStoreRepositoryInterface;
use Slink\Tag\Domain\Specification\TagDuplicateSpecificationInterface;
use Slink\Tag\Domain\Tag;
use Slink\Tag\Domain\ValueObject\TagName;
use Slink\Tag\Domain\ValueObject\TagParent;
use Slink\Tag\Domain\ValueObject\TagPath;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class MoveTagHandlerTest extends TestCase {

  #[Test]
  public function itMovesTagToNewParent(): void {
    $userId = ID::generate();
    $tag = Tag::create(ID::generate(), $userId, TagName::fromString('tag'));
    $parent = new TagParent(ID::generate(), $userId, TagPath::fromString('#1/2'));
    $tagRepository = $this->createStub(TagRepositoryInterface::class);
    $tagRepository->method('parent')->willReturn($parent);

    $stored = $this->move($tag, $tagRepository, true, $parent->id);

    $this->assertEquals($parent->id, $stored->getParentId());
    $this->assertEquals('#1/2/tag', $stored->getPath()->getValue());
  }

  #[Test]
  public function itMovesTagToRoot(): void {
    $userId = ID::generate();
    $parent = new TagParent(ID::generate(), $userId, TagPath::fromString('#parent'));
    $tag = Tag::create(ID::generate(), $userId, TagName::fromString('tag'), $parent);

    $stored = $this->move($tag, $this->createStub(TagRepositoryInterface::class), true, null);

    $this->assertNull($stored->getParentId());
    $this->assertEquals('#tag', $stored->getPath()->getValue());
  }

  #[Test]
  public function itThrowsWhenUserMayNotEditTag(): void {
    $tag = Tag::create(ID::generate(), ID::generate(), TagName::fromString('tag'));

    $this->expectException(TagAccessDeniedException::class);

    $this->move($tag, $this->createStub(TagRepositoryInterface::class), false, ID::generate());
  }

  private function move(Tag $tag, TagRepositoryInterface $tagRepository, bool $granted, ?ID $parentId): Tag {
    $tagStore = $this->createStub(TagStoreRepositoryInterface::class);
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $stored = null;

    $tagStore->method('get')->willReturn($tag);
    $tagStore->method('store')->willReturnCallback(function (Tag $tag) use (&$stored): void {
      $stored = $tag;
    });
    $access->method('isGranted')->willReturn($granted);

    $handler = new MoveTagHandler(
      $tagStore,
      $this->createStub(TagDuplicateSpecificationInterface::class),
      $tagRepository,
      $access,
    );

    $handler(new MoveTagCommand($tag->aggregateRootId()->toString(), $parentId?->toString()), $tag->getUserId()->toString());

    $this->assertInstanceOf(Tag::class, $stored);

    return $stored;
  }
}
