<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1218')]
final class ShareListFilterTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private string $firstImage = '';
  private string $secondImage = '';
  private string $collection = '';

  /** @var array<string, string> */
  private array $shares = [];

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('share-filter-owner@local.test', 'sharefilterowner', self::PASSWORD);
    $this->createUser('share-filter-non-owner@local.test', 'sharefilternonowner', self::PASSWORD);
    $this->ownerToken = $this->login('sharefilterowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('sharefilternonowner', self::PASSWORD);

    $this->firstImage = $this->uploadImage($this->ownerToken, false);
    $this->secondImage = $this->uploadImage($this->ownerToken, false);
    $this->collection = $this->createCollection($this->ownerToken);

    $this->shares = [
      'first' => $this->published($this->ownerToken, $this->createImageShare($this->ownerToken, $this->firstImage)),
      'second' => $this->published($this->ownerToken, $this->createImageShare($this->ownerToken, $this->secondImage)),
      'collection' => $this->createCollectionShare($this->ownerToken, $this->collection),
    ];
  }

  /**
   * @param list<string> $expected
   */
  #[Test]
  #[TestWith(['', ['first', 'second', 'collection']])]
  #[TestWith(['type=all', ['first', 'second', 'collection']])]
  #[TestWith(['type=image', ['first', 'second']])]
  #[TestWith(['type=collection', ['collection']])]
  public function theTypeFilterNarrowsTheListByResourceType(string $query, array $expected): void {
    self::assertSame($this->named($expected), $this->listed($query, $this->ownerToken));
  }

  #[Test]
  public function theShareableScopeListsTheSharesOfThatResourceOfThatType(): void {
    self::assertSame($this->named(['first']), $this->listed($this->scope($this->firstImage, 'image'), $this->ownerToken));
    self::assertSame($this->named(['collection']), $this->listed($this->scope($this->collection, 'collection'), $this->ownerToken));
    self::assertSame([], $this->listed($this->scope($this->collection, 'image'), $this->ownerToken));
    self::assertSame([], $this->listed($this->scope($this->firstImage, 'collection'), $this->ownerToken));
  }

  #[Test]
  public function searchMatchesACollectionNameAndAnImageFileName(): void {
    self::assertSame($this->named(['collection']), $this->listed('searchTerm=functional-coll', $this->ownerToken));
    self::assertSame($this->named(['second']), $this->listed('searchTerm=' . $this->secondImage . '.png', $this->ownerToken));
    self::assertSame([], $this->listed('searchTerm=no-such-name', $this->ownerToken));
  }

  #[Test]
  public function eachListedShareReportsItsResourceTypeAndShortLinkPrefix(): void {
    self::assertSame(200, $this->apiRequest('GET', '/api/shares', $this->ownerToken));

    /** @var array{data: list<array{shareId: string, type: string, shareUrl: string}>} $payload */
    $payload = $this->responsePayload();
    $shown = [];

    foreach ($payload['data'] as $share) {
      $shown[$share['shareId']] = [$share['type'], \explode('/', (string) \parse_url($share['shareUrl'], PHP_URL_PATH))[1]];
    }

    self::assertEquals([
      $this->shares['first'] => ['image', 'i'],
      $this->shares['second'] => ['image', 'i'],
      $this->shares['collection'] => ['collection', 'c'],
    ], $shown);
  }

  #[Test]
  public function anOwnerListsOnlySharesOfTheirOwnResources(): void {
    $foreign = $this->published(
      $this->nonOwnerToken,
      $this->createImageShare($this->nonOwnerToken, $this->uploadImage($this->nonOwnerToken, false)),
    );

    self::assertSame([$foreign], $this->listed('', $this->nonOwnerToken));
    self::assertSame([], $this->listed($this->scope($this->firstImage, 'image'), $this->nonOwnerToken));
    self::assertSame($this->named(['first', 'second', 'collection']), $this->listed('', $this->ownerToken));
  }

  #[Test]
  public function existsSharesTheTypeFilter(): void {
    self::assertSame(['exists' => true], $this->exists('type=image'));
    self::assertSame(['exists' => true], $this->exists('type=collection'));
    self::assertSame(['exists' => true], $this->exists('type=all'));
    self::assertSame(['exists' => false], $this->exists('type=video'));
  }

  #[Test]
  public function aResourceTypeWithoutSharesIsAValidFilter(): void {
    self::assertSame([], $this->listed('type=video', $this->ownerToken));
    self::assertSame([], $this->listed($this->scope($this->firstImage, 'video'), $this->ownerToken));
  }

  private function published(string $token, string $shareId): string {
    $this->publishShare($token, $shareId);

    return $shareId;
  }

  private function scope(string $resourceId, string $type): string {
    return \sprintf('shareableId=%s&shareableType=%s', $resourceId, $type);
  }

  /**
   * @param list<string> $names
   * @return list<string>
   */
  private function named(array $names): array {
    $ids = \array_map(fn (string $name): string => $this->shares[$name], $names);
    \sort($ids);

    return $ids;
  }

  /**
   * @return list<string>
   */
  private function listed(string $query, string $token): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/shares?' . $query, $token));

    /** @var array{data: list<array{shareId: string}>} $payload */
    $payload = $this->responsePayload();
    $ids = \array_column($payload['data'], 'shareId');
    \sort($ids);

    return $ids;
  }

  /**
   * @return array<string, mixed>
   */
  private function exists(string $query): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/shares/exists?' . $query, $this->ownerToken));

    return $this->responsePayload();
  }
}
