<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class TagRouteTest extends HttpTestCase {
  use DrivesRoutes;

  #[Test]
  public function theOwnerTagsListsAndUntagsUnderTheResource(): void {
    $this->bootActors();
    $image = $this->image();
    $tag = $this->tagged('alpha');
    $tags = \sprintf('/api/media/%s/tags', $image);
    $one = $tags . '/' . $tag;

    self::assertSame(204, $this->call('POST', $one), $this->content());
    self::assertSame([$tag], \array_column($this->data($tags), 'id'));
    self::assertSame(204, $this->call('DELETE', $one), $this->content());
    self::assertSame([], $this->data($tags));
  }

  #[Test]
  #[TestWith(['nonOwner', 400])]
  #[TestWith(['guest', 401])]
  public function othersNeitherReadNorChangeTheTags(string $actor, int $status): void {
    $this->bootActors();
    $image = $this->image();
    $tag = $this->tagged('alpha');
    $tags = \sprintf('/api/media/%s/tags', $image);
    $this->succeed('POST', $tags . '/' . $tag);

    self::assertSame($status, $this->call('GET', $tags, $actor), $this->content());
    self::assertSame($status, $this->call('POST', $tags . '/' . $tag, $actor), $this->content());
    self::assertSame($status, $this->call('DELETE', $tags . '/' . $tag, $actor), $this->content());
    self::assertSame([$tag], \array_column($this->data($tags), 'id'));
  }

  #[Test]
  public function aCollectionCannotBeTaggedOrBookmarked(): void {
    $this->bootActors();
    $image = $this->image();
    $tag = $this->tagged('alpha');
    $collection = $this->collection($image);
    $base = '/api/collections/' . $collection;

    foreach ([
      ['GET', '/tags'],
      ['POST', '/tags/' . $tag],
      ['DELETE', '/tags/' . $tag],
      ['POST', '/bookmark'],
      ['DELETE', '/bookmark'],
      ['GET', '/bookmark/status'],
      ['GET', '/bookmarkers'],
    ] as [$method, $suffix]) {
      self::assertSame(404, $this->call($method, $base . $suffix), $method . ' ' . $suffix);
    }

    self::assertSame(0, $this->countRowsByColumn('resource_tag', 'resource_id', $collection));
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', $collection));

    $this->succeed('POST', \sprintf('/api/media/%s/tags/%s', $image, $tag));
    $this->succeed('POST', $base . '/shares');
  }

  #[Test]
  public function aTagCountsItsResourcesUnderTheNewKey(): void {
    $this->bootActors();
    $tag = $this->tagged('alpha');
    $this->succeed('POST', \sprintf('/api/media/%s/tags/%s', $this->image(), $tag));
    $this->succeed('POST', \sprintf('/api/media/%s/tags/%s', $this->image(), $tag));

    $listed = $this->data('/api/tags')[0];
    $single = $this->answer('/api/tags/' . $tag)['data'];
    self::assertIsArray($single);

    foreach ([$listed, $single] as $row) {
      self::assertSame(2, $row['resourceCount'] ?? null);
      self::assertArrayNotHasKey('imageCount', $row);
    }
  }
}
