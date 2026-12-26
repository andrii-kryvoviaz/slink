<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class ShareAccessContractTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $imageId = '';
  private string $share = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  private function bootShare(): void {
    $this->bootActors();
    $this->imageId = $this->uploadImage($this->ownerToken, false);
    $this->share = $this->createImageShare($this->ownerToken, $this->imageId);
  }

  #[Test]
  public function listAnswersForTheCallersPublishedSharesOnly(): void {
    $this->bootShare();
    $path = \sprintf('/api/media/%s/shares', $this->imageId);

    self::assertSame([], $this->rows($path, $this->ownerToken));

    $this->publishShare($this->ownerToken, $this->share);

    self::assertCount(1, $this->rows($path, $this->ownerToken));
    self::assertSame([], $this->rows($path, $this->nonOwnerToken));
    self::assertSame([], $this->rows('/api/shares', $this->nonOwnerToken));
  }

  #[Test]
  #[TestWith(['/api/shares'])]
  public function guestIsRefused(string $path): void {
    self::assertSame(401, $this->sendJson('GET', $path));
  }

  /**
   * @param array<string, string> $body
   */
  #[Test]
  #[TestWith(['publish', []])]
  #[TestWith(['unpublish', []])]
  #[TestWith(['password', ['password' => 'SharePw123!']])]
  #[TestWith(['expiration', ['expiresAt' => '2099-01-01T00:00:00+00:00']])]
  public function onlyTheOwnerChangesAShare(string $action, array $body): void {
    $this->bootShare();
    $path = \sprintf('/api/share/%s/%s', $this->share, $action);

    self::assertSame(401, $this->sendJson('PUT', $path, null, $body));
    self::assertSame(400, $this->sendJson('PUT', $path, $this->nonOwnerToken, $body));
    self::assertSame(204, $this->sendJson('PUT', $path, $this->ownerToken, $body));
  }
}
