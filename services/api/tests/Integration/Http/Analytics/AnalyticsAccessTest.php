<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Analytics;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class AnalyticsAccessTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->login('contractnonowner', self::PASSWORD);
  }

  private function bootAdminAndImage(): string {
    $this->bootActors();
    $this->uploadImage($this->ownerToken, false);

    return $this->bootAdmin();
  }

  #[Test]
  public function adminReadsImageAnalytics(): void {
    $admin = $this->bootAdminAndImage();

    $payload = $this->read('/api/analytics/media', $admin);

    self::assertSame(['data', 'availableIntervals'], \array_slice(\array_keys($payload), 0, 2));
    self::assertIsArray($payload['data']);
    self::assertSame(1, \array_sum(\array_column($payload['data'], 'count')));

    foreach ($payload['data'] as $point) {
      self::assertIsArray($point);
      self::assertSame(['date', 'count'], \array_keys($point));
    }

    self::assertSame(
      [
        'today', 'current_week', 'last_week', 'last_7_days', 'current_month',
        'last_month', 'last_30_days', 'current_year', 'all_time',
      ],
      \array_keys((array) $payload['availableIntervals']),
    );
  }

  #[Test]
  public function adminReadsUserAnalytics(): void {
    $admin = $this->bootAdminAndImage();

    self::assertSame(['data' => ['active' => 3]], $this->read('/api/analytics/user', $admin));
  }

  #[Test]
  #[TestWith(['/api/analytics/media'])]
  #[TestWith(['/api/analytics/user'])]
  public function plainUserAndGuestAreRefused(string $path): void {
    $this->bootActors();

    self::assertSame(403, $this->sendJson('GET', $path, $this->ownerToken));
    self::assertSame(401, $this->sendJson('GET', $path));
  }
}
