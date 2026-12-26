<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class FeedGuardTest extends HttpTestCase {
  use DrivesFeeds;

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('feed-guard-owner@local.test', 'feedguardowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedguardowner', self::PASSWORD);
  }

  private function exploreUuid(): string {
    $this->database();

    return (string) $this->database()->fetchOne("SELECT uuid FROM feed WHERE type = 'explore'");
  }

  #[Test]
  #[TestWith([true, 200])]
  #[TestWith([false, 401])]
  public function theExploreFeedByItsIdIsGuardedLikeItsPath(bool $allowed, int $status): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => $allowed]);
    $uuid = $this->exploreUuid();

    self::assertSame($status, $this->sendJson('GET', '/api/feeds/explore/items'));
    self::assertSame($status, $this->sendJson('GET', '/api/feeds/' . $uuid . '/items'));
  }

  #[Test]
  #[TestWith(['0'])]
  #[TestWith(['-1'])]
  #[TestWith(['101'])]
  #[TestWith(['9223372036854775807'])]
  public function aLimitOutsideOneToAHundredIsRejectedLikeAnyInvalidQueryValue(string $limit): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->database();
    $this->uploadImage($this->ownerToken, true);
    $this->database();

    self::assertSame(404, $this->sendJson('GET', '/api/feeds/explore/items?limit=' . $limit, $this->ownerToken));
    $properties = $this->violatedProperties();
    self::assertCount(1, $properties);
    self::assertStringStartsWith('limit', $properties[0]);
  }

  #[Test]
  public function aLimitOfAHundredIsServed(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->database();

    self::assertSame(200, $this->sendJson('GET', '/api/feeds/explore/items?limit=100'));
  }
}
