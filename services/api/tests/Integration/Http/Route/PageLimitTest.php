<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class PageLimitTest extends HttpTestCase {
  use DrivesRoutes;

  #[Test]
  public function anEmptyUserPageHasNoNextLink(): void {
    $this->bootActors();

    $payload = $this->answer('/api/users/1?limit=0', 'admin');

    self::assertSame([], $payload['data']);
    self::assertArrayNotHasKey('next', $payload['meta']);
  }

  #[Test]
  public function anEmptyTagLimitReportsTheFetchedPageSize(): void {
    $this->bootActors();

    foreach (range(1, 11) as $number) {
      $this->tagged('tag-' . $number);
    }

    $payload = $this->answer('/api/tags?limit=');

    self::assertCount(11, $payload['data']);
    self::assertSame(50, $payload['meta']['size']);
    self::assertArrayNotHasKey('next', $payload['meta']);
  }
}
