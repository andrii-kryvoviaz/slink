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
    foreach (['media', 'image'] as $prefix) {
      yield $prefix . ' add bookmark' => ['POST', '/api/' . $prefix . '/%s/bookmark'];
      yield $prefix . ' remove bookmark' => ['DELETE', '/api/' . $prefix . '/%s/bookmark'];
      yield $prefix . ' bookmark status' => ['GET', '/api/' . $prefix . '/%s/bookmark/status'];
      yield $prefix . ' bookmarkers' => ['GET', '/api/' . $prefix . '/%s/bookmarkers'];
      yield $prefix . ' create comment' => ['POST', '/api/' . $prefix . '/%s/comments'];
    }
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
