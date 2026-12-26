<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedListingTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  #[Test]
  public function imagesAddedInOneCallAreListedNewestFirst(): void {
    $this->createUser('feed-listing-owner@local.test', 'feedlistingowner', self::PASSWORD);
    $token = $this->login('feedlistingowner', self::PASSWORD);
    $collection = $this->createCollection($token);
    $added = [];

    for ($image = 0; $image < 3; $image++) {
      $added[] = $this->uploadImage($token, false);
    }

    $this->added($token, $collection, ...$added);
    $this->database();

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/feeds/%s/items', $collection), $token));

    /** @var array{data: list<array{resource: array{id: string}}>} $listing */
    $listing = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    self::assertSame(\array_reverse($added), \array_column(\array_column($listing['data'], 'resource'), 'id'));
  }
}
