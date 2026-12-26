<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Notification;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class NotificationAccessContractTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  private function bootNotification(): string {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);
    self::assertSame(201, $this->sendJson('POST', \sprintf('/api/image/%s/bookmark', $image), $this->nonOwnerToken));

    $id = $this->rows('/api/notifications', $this->ownerToken)[0]['id'];
    self::assertIsString($id);

    return $id;
  }

  private function unread(): mixed {
    return $this->read('/api/notifications/unread-count', $this->ownerToken)['count'];
  }

  #[Test]
  public function existsAndUnreadCountAnswerForTheCallerOnly(): void {
    $this->bootNotification();

    self::assertSame(['exists' => true], $this->read('/api/notifications/exists', $this->ownerToken));
    self::assertSame(['count' => 1], $this->read('/api/notifications/unread-count', $this->ownerToken));
    self::assertSame(['exists' => false], $this->read('/api/notifications/exists', $this->nonOwnerToken));
    self::assertSame(['count' => 0], $this->read('/api/notifications/unread-count', $this->nonOwnerToken));
  }

  #[Test]
  #[TestWith(['GET', '/api/notifications/exists'])]
  #[TestWith(['GET', '/api/notifications/unread-count'])]
  #[TestWith(['POST', '/api/notifications/mark-all-read'])]
  #[TestWith(['POST', '/api/notifications/' . self::UNKNOWN_ID . '/read'])]
  public function guestIsRefused(string $method, string $path): void {
    self::assertSame(401, $this->sendJson($method, $path));
  }

  #[Test]
  public function onlyTheRecipientMarksANotificationRead(): void {
    $path = \sprintf('/api/notifications/%s/read', $this->bootNotification());

    self::assertSame(403, $this->sendJson('POST', $path, $this->nonOwnerToken));
    self::assertSame(1, $this->unread());
    self::assertSame(204, $this->sendJson('POST', $path, $this->ownerToken));
    self::assertSame(0, $this->unread());
  }

  #[Test]
  public function markAllReadLeavesOtherUsersNotificationsUnread(): void {
    $this->bootNotification();

    self::assertSame(204, $this->sendJson('POST', '/api/notifications/mark-all-read', $this->nonOwnerToken));
    self::assertSame(1, $this->unread());
  }
}
