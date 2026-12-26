<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class TagCrudTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  private function deleteTag(string $token, string $tagId): int {
    return $this->apiRequest('DELETE', \sprintf('/api/tags/%s', $tagId), $token);
  }

  /**
   * @return list<string>
   */
  private function ownerPaths(): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/tags?orderBy=path', $this->ownerToken));

    /** @var list<array{path: string}> $tags */
    $tags = $this->responsePayload()['data'] ?? [];

    return \array_column($tags, 'path');
  }

  #[Test]
  public function nameIsUniqueUnderTheSameParentOnly(): void {
    $this->bootActors();
    $parent = $this->createTag($this->ownerToken, 'travel');

    self::assertSame(400, $this->requestTag($this->ownerToken, 'travel'));
    self::assertSame(['name'], $this->violatedProperties());
    self::assertSame(201, $this->requestTag($this->ownerToken, 'travel', $parent));
    self::assertSame(400, $this->requestTag($this->ownerToken, 'travel', $parent));
    self::assertSame(['#travel', '#travel/travel'], $this->ownerPaths());
  }

  #[Test]
  public function listByIdsHoldsOnlyTheRequestedTagsOfTheOwner(): void {
    $this->bootActors();
    $travel = $this->createTag($this->ownerToken, 'travel');
    $this->createTag($this->ownerToken, 'work');
    $foreign = $this->createTag($this->nonOwnerToken, 'home');
    $query = \http_build_query(['ids' => [$travel, $foreign]]);

    self::assertSame(200, $this->apiRequest('GET', '/api/tags?' . $query, $this->ownerToken));

    /** @var list<array{id: string, name: string}> $tags */
    $tags = $this->responsePayload()['data'] ?? [];

    self::assertSame([$travel => 'travel'], \array_column($tags, 'name', 'id'));
  }

  #[Test]
  public function ownerDeletesTag(): void {
    $this->bootActors();
    $tag = $this->createTag($this->ownerToken, 'travel');
    $this->createTag($this->ownerToken, 'work');

    self::assertSame(204, $this->deleteTag($this->ownerToken, $tag));
    self::assertSame(['#work'], $this->ownerPaths());
  }

  #[Test]
  public function nonOwnerCannotDeleteTag(): void {
    $this->bootActors();
    $tag = $this->createTag($this->ownerToken, 'travel');

    self::assertSame(400, $this->deleteTag($this->nonOwnerToken, $tag));
    self::assertSame(['#travel'], $this->ownerPaths());
  }
}
