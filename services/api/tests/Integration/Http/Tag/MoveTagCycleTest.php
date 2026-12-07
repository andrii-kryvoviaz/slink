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

  private function bootOwner(): void {
    $this->createUser('tag-cycle-owner@local.test', 'tagcycleowner', self::PASSWORD);
    $this->ownerToken = $this->login('tagcycleowner', self::PASSWORD);
  }

  private function createTag(string $name, ?string $parentId = null): string {
    $status = $this->apiRequest(
      'POST',
      '/api/tags',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name, 'parentId' => $parentId], JSON_THROW_ON_ERROR),
    );

    self::assertSame(201, $status, 'Create tag failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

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
    $this->bootOwner();
    $tag = $this->createTag('solo');

    self::assertSame(400, $this->moveTag($tag, $tag));
    self::assertSame($this->invalidTitle(), $this->errorTitle());
    self::assertSame('#solo', $this->pathOf($tag));
  }

  #[Test]
  public function movingTagUnderItsChildIsRejected(): void {
    $this->bootOwner();
    $parent = $this->createTag('parent');
    $child = $this->createTag('child', $parent);

    self::assertSame(400, $this->moveTag($parent, $child));
    self::assertSame($this->invalidTitle(), $this->errorTitle());
    self::assertSame('#parent/child', $this->pathOf($child));
  }

  #[Test]
  public function movingRelocatedTagUnderItsChildIsRejected(): void {
    $this->bootOwner();
    $outer = $this->createTag('outer');
    $middle = $this->createTag('middle', $outer);
    $leaf = $this->createTag('leaf', $middle);
    $bucket = $this->createTag('bucket');

    self::assertSame(204, $this->moveTag($outer, $bucket));
    self::assertSame(400, $this->moveTag($middle, $leaf));
    self::assertSame($this->invalidTitle(), $this->errorTitle());
    self::assertSame('#bucket/outer/middle/leaf', $this->pathOf($leaf));
  }

  #[Test]
  public function movingRelocatedTagUnderItsFormerPathIsAllowed(): void {
    $this->bootOwner();
    $outer = $this->createTag('outer');
    $middle = $this->createTag('middle', $outer);
    $bucket = $this->createTag('bucket');

    self::assertSame(204, $this->moveTag($outer, $bucket));

    $twin = $this->createTag('outer');
    $target = $this->createTag('middle', $twin);

    self::assertSame(204, $this->moveTag($middle, $target));
    self::assertSame('#outer/middle/middle', $this->pathOf($middle));
  }
}
