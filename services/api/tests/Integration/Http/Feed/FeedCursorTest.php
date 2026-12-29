<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class FeedCursorTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesListing;
  use DrivesFeeds;

  private const string FEED = '/api/feeds/explore/items';

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->createUser('feed-cursor-owner@local.test', 'feedcursorowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedcursorowner', self::PASSWORD);
  }

  #[Test]
  #[TestWith(['abc'])]
  #[TestWith(['2026-13-01 00:00:00.000000'])]
  #[TestWith(['2026-02-30 00:00:00.000000'])]
  #[TestWith(["2026-01-01 00:00:00.000000\0"])]
  public function aCursorWhoseKeyIsNotADateStartsTheExplorePageInsteadOfFailing(string $key): void {
    $this->database();
    $this->uploadImage($this->ownerToken, true);
    $this->uploadImage($this->ownerToken, true);
    $this->database();

    $cursor = base64_encode(json_encode(['key' => $key, 'id' => 'x'], JSON_THROW_ON_ERROR));
    $first = $this->listing(self::FEED);
    $malformed = $this->listing(self::FEED . '?cursor=' . rawurlencode($cursor));

    self::assertNotSame([], $first['data']);
    self::assertSame($this->resourceIds($first['data']), $this->resourceIds($malformed['data']));
  }
}
