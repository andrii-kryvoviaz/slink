<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class FeatureGuestTest extends HttpTestCase {
  use DrivesContracts;

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function memberPaths(): iterable {
    yield 'add bookmark' => ['POST', '/api/media/%s/bookmark'];
    yield 'remove bookmark' => ['DELETE', '/api/media/%s/bookmark'];
    yield 'bookmark status' => ['GET', '/api/media/%s/bookmark/status'];
    yield 'bookmarkers' => ['GET', '/api/media/%s/bookmarkers'];
    yield 'create comment' => ['POST', '/api/media/%s/comments'];
  }

  #[Test]
  #[DataProvider('memberPaths')]
  public function aGuestIsUnauthorizedWhetherOrNotTheImageExists(string $method, string $path): void {
    $this->setAccessSettings([]);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $ownerToken = $this->login('owneruser', self::PASSWORD);
    $body = $method === 'POST' ? ['content' => 'words'] : null;
    $ids = [
      'public' => $this->uploadImage($ownerToken, true),
      'private' => $this->uploadImage($ownerToken, false),
      'unknown' => self::UNKNOWN_ID,
    ];

    foreach ($ids as $case => $id) {
      self::assertSame(401, $this->sendJson($method, \sprintf($path, $id), null, $body), $case);
    }
  }
}
