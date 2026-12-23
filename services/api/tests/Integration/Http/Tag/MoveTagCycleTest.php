<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Exception\InvalidTagMoveException;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Tests\Integration\Http\HttpTestCase;

final class MoveTagCycleTest extends HttpTestCase {
  private string $ownerToken = '';

  private function moveTag(string $tagId, ?string $parentId): int {
    return $this->apiRequest(
      'PATCH',
      '/api/tags/move',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $tagId, 'newParentId' => $parentId], JSON_THROW_ON_ERROR),
    );
  }

  private function pathOf(string $tagId): string {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    /** @var TagRepositoryInterface $repository */
    $repository = static::getContainer()->get(TagRepositoryInterface::class);

    return $repository->oneById(ID::fromString($tagId))->getPath();
  }

  private function errorTitle(): mixed {
    $error = $this->responsePayload()['error'] ?? [];

    return \is_array($error) ? ($error['title'] ?? null) : null;
  }

  private function invalidTitle(): string {
    return \str_replace('\\', '.', InvalidTagMoveException::class);
  }

  #[Test]
  public function movingTagUnderItselfIsRejected(): void {
    $this->ownerToken = $this->actor('owner');
    $tag = $this->createTag($this->ownerToken, 'solo');

    self::assertSame(400, $this->moveTag($tag, $tag));
    self::assertSame($this->invalidTitle(), $this->errorTitle());
    self::assertSame('#solo', $this->pathOf($tag));
  }

  #[Test]
  public function movingTagUnderItsChildIsRejected(): void {
    $this->ownerToken = $this->actor('owner');
    $parent = $this->createTag($this->ownerToken, 'parent');
    $child = $this->createTag($this->ownerToken, 'child', $parent);

    self::assertSame(400, $this->moveTag($parent, $child));
    self::assertSame($this->invalidTitle(), $this->errorTitle());
    self::assertSame('#parent/child', $this->pathOf($child));
  }

  #[Test]
  public function movingRelocatedTagUnderItsChildIsRejected(): void {
    $this->ownerToken = $this->actor('owner');
    $outer = $this->createTag($this->ownerToken, 'outer');
    $middle = $this->createTag($this->ownerToken, 'middle', $outer);
    $leaf = $this->createTag($this->ownerToken, 'leaf', $middle);
    $bucket = $this->createTag($this->ownerToken, 'bucket');

    self::assertSame(204, $this->moveTag($outer, $bucket));
    self::assertSame(400, $this->moveTag($middle, $leaf));
    self::assertSame($this->invalidTitle(), $this->errorTitle());
    self::assertSame('#bucket/outer/middle/leaf', $this->pathOf($leaf));
  }

  #[Test]
  public function movingRelocatedTagUnderItsFormerPathIsAllowed(): void {
    $this->ownerToken = $this->actor('owner');
    $outer = $this->createTag($this->ownerToken, 'outer');
    $middle = $this->createTag($this->ownerToken, 'middle', $outer);
    $bucket = $this->createTag($this->ownerToken, 'bucket');

    self::assertSame(204, $this->moveTag($outer, $bucket));

    $twin = $this->createTag($this->ownerToken, 'outer');
    $target = $this->createTag($this->ownerToken, 'middle', $twin);

    self::assertSame(204, $this->moveTag($middle, $target));
    self::assertSame('#outer/middle/middle', $this->pathOf($middle));
  }
}
