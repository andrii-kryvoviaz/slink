<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1220')]
final class ResourceTagFilterTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  /**
   * @var array<string, string>
   */
  private array $tags = [];

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('filter-owner@local.test', 'filterowner', self::PASSWORD);
    $this->createUser('filter-non-owner@local.test', 'filternonowner', self::PASSWORD);
    $this->ownerToken = $this->login('filterowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('filternonowner', self::PASSWORD);

    $travel = $this->createTag($this->ownerToken, 'travel');
    self::assertSame(201, $this->sendJson('POST', '/api/tags', $this->ownerToken, ['name' => 'alps', 'parentId' => $travel]));
    $this->tags = [
      'travel' => $travel,
      'alps' => $this->extractId((string) $this->client->getResponse()->getContent()),
      'work' => $this->createTag($this->ownerToken, 'work'),
    ];
  }

  /**
   * @return iterable<string, array{list<string>, bool, list<string>}>
   */
  public static function imageFilters(): iterable {
    yield 'a parent tag matches its child' => [['travel'], false, ['both', 'nested', 'hidden']];
    yield 'any of two tags' => [['travel', 'work'], false, ['both', 'nested', 'errand', 'hidden']];
    yield 'all of two tags' => [['travel', 'work'], true, ['both', 'nested']];
    yield 'a child tag does not match its parent' => [['alps'], false, ['nested']];
  }

  /**
   * @param list<string> $filter
   * @param list<string> $history
   */
  #[Test]
  #[DataProvider('imageFilters')]
  public function historyAppliesTheTagFilterAndExploreListsEveryPublicImage(
    array $filter,
    bool $requireAllTags,
    array $history,
  ): void {
    $images = [
      'both' => $this->taggedImage(true, ['travel', 'work']),
      'nested' => $this->taggedImage(true, ['alps', 'work']),
      'errand' => $this->taggedImage(true, ['work']),
      'plain' => $this->taggedImage(true, []),
      'hidden' => $this->taggedImage(false, ['travel']),
      'foreign' => $this->imageTaggedByTheNonOwner('travel'),
    ];
    $query = \http_build_query([
      'tagIds' => \array_map(fn (string $name): string => $this->tags[$name], $filter),
      'requireAllTags' => (int) $requireAllTags,
      'limit' => 50,
    ]);
    $expected = static fn (array $names): array => \array_map(static fn (string $name): string => $images[$name], $names);

    self::assertEqualsCanonicalizing(
      $expected(['both', 'nested', 'errand', 'plain', 'foreign']),
      \array_column(\array_column($this->rows('/api/feeds/explore/items?' . $query, $this->ownerToken), 'resource'), 'id'),
    );
    self::assertEqualsCanonicalizing(
      $expected($history),
      \array_column($this->rows('/api/media?' . $query, $this->ownerToken), 'id'),
    );
  }

  /**
   * @param list<string> $names
   */
  private function taggedImage(bool $isPublic, array $names): string {
    $image = $this->uploadImage($this->ownerToken, $isPublic);

    foreach ($names as $name) {
      self::assertSame(204, $this->sendJson('POST', \sprintf('/api/media/%s/tags/%s', $image, $this->tags[$name]), $this->ownerToken));
    }

    return $image;
  }

  private function imageTaggedByTheNonOwner(string $name): string {
    $image = $this->uploadImage($this->nonOwnerToken, true);
    $tag = $this->createTag($this->nonOwnerToken, $name);
    self::assertSame(204, $this->sendJson('POST', \sprintf('/api/media/%s/tags/%s', $image, $tag), $this->nonOwnerToken));

    return $image;
  }
}
