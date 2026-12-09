<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use PHPUnit\Framework\Attributes\Test;
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Tests\Integration\Http\HttpTestCase;

final class TagParentAccessTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->createUser('tag-parent-owner@local.test', 'tagparentowner', self::PASSWORD);
    $this->createUser('tag-parent-non-owner@local.test', 'tagparentnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('tagparentowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('tagparentnonowner', self::PASSWORD);
  }

  private function createTag(string $token, string $name, ?string $parentId = null): int {
    return $this->apiRequest(
      'POST',
      '/api/tags',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name, 'parentId' => $parentId], JSON_THROW_ON_ERROR),
    );
  }

  private function ownTag(string $token, string $name): string {
    self::assertSame(201, $this->createTag($token, $name), 'Create tag failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function moveTag(string $token, string $tagId, ?string $newParentId): int {
    return $this->apiRequest(
      'PATCH',
      '/api/tags/move',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $tagId, 'newParentId' => $newParentId], JSON_THROW_ON_ERROR),
    );
  }

  /**
   * @return array<string, list<string>>
   */
  private function ownerTree(): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/tags?rootOnly=1&includeChildren=1', $this->ownerToken));

    /** @var list<array{path: string, children?: list<array{path: string}>}> $roots */
    $roots = $this->responsePayload()['data'] ?? [];
    $tree = [];

    foreach ($roots as $root) {
      $tree[$root['path']] = \array_column($root['children'] ?? [], 'path');
    }

    return $tree;
  }

  private function deniedTitle(): string {
    return \str_replace('\\', '.', TagAccessDeniedException::class);
  }

  private function errorTitle(): mixed {
    $error = $this->responsePayload()['error'] ?? [];

    return \is_array($error) ? ($error['title'] ?? null) : null;
  }

  #[Test]
  public function creatingTagUnderNonOwnedParentIsDenied(): void {
    $this->bootActors();
    $parent = $this->ownTag($this->ownerToken, 'parent');

    self::assertSame(400, $this->createTag($this->nonOwnerToken, 'stray', $parent));
    self::assertSame($this->deniedTitle(), $this->errorTitle());
    self::assertSame(['#parent' => []], $this->ownerTree());
  }

  #[Test]
  public function movingTagUnderNonOwnedParentIsDenied(): void {
    $this->bootActors();
    $parent = $this->ownTag($this->ownerToken, 'parent');
    $stray = $this->ownTag($this->nonOwnerToken, 'stray');

    self::assertSame(400, $this->moveTag($this->nonOwnerToken, $stray, $parent));
    self::assertSame($this->deniedTitle(), $this->errorTitle());
    self::assertSame(['#parent' => []], $this->ownerTree());
  }

  #[Test]
  public function creatingTagUnderOwnParentNestsIt(): void {
    $this->bootActors();
    $parent = $this->ownTag($this->ownerToken, 'parent');

    self::assertSame(201, $this->createTag($this->ownerToken, 'child', $parent));
    self::assertSame(['#parent' => ['#parent/child']], $this->ownerTree());
  }

  #[Test]
  public function movingTagUnderOwnParentNestsIt(): void {
    $this->bootActors();
    $parent = $this->ownTag($this->ownerToken, 'parent');
    $child = $this->ownTag($this->ownerToken, 'child');

    self::assertSame(204, $this->moveTag($this->ownerToken, $child, $parent));
    self::assertSame(['#parent' => ['#parent/child']], $this->ownerTree());
  }
}
