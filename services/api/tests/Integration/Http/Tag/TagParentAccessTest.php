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
    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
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
  private function tree(string $token): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/tags?rootOnly=1&includeChildren=1', $token));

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
    $parent = $this->createTag($this->ownerToken, 'parent');

    self::assertSame(400, $this->requestTag($this->nonOwnerToken, 'stray', $parent));
    self::assertSame($this->deniedTitle(), $this->errorTitle());
    self::assertSame(['#parent' => []], $this->tree($this->ownerToken));
  }

  #[Test]
  public function movingTagUnderNonOwnedParentIsDenied(): void {
    $this->bootActors();
    $parent = $this->createTag($this->ownerToken, 'parent');
    $stray = $this->createTag($this->nonOwnerToken, 'stray');

    self::assertSame(400, $this->moveTag($this->nonOwnerToken, $stray, $parent));
    self::assertSame($this->deniedTitle(), $this->errorTitle());
    self::assertSame(['#parent' => []], $this->tree($this->ownerToken));
    self::assertSame(['#stray' => []], $this->tree($this->nonOwnerToken));
  }

  #[Test]
  public function creatingTagUnderOwnParentNestsIt(): void {
    $this->bootActors();
    $parent = $this->createTag($this->ownerToken, 'parent');

    self::assertSame(201, $this->requestTag($this->ownerToken, 'child', $parent));
    self::assertSame(['#parent' => ['#parent/child']], $this->tree($this->ownerToken));
  }

  #[Test]
  public function movingTagUnderOwnParentNestsIt(): void {
    $this->bootActors();
    $parent = $this->createTag($this->ownerToken, 'parent');
    $child = $this->createTag($this->ownerToken, 'child');

    self::assertSame(204, $this->moveTag($this->ownerToken, $child, $parent));
    self::assertSame(['#parent' => ['#parent/child']], $this->tree($this->ownerToken));
  }
}
