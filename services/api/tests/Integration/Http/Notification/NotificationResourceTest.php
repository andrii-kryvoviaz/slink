<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Notification;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class NotificationResourceTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $imageId = '';

  private function seed(): void {
    $this->setAccessSettings([]);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
    $this->imageId = $this->uploadImage($this->ownerToken, true);
  }

  private function comment(string $token, ?string $referencedCommentId = null): string {
    $body = ['content' => 'words'];

    if ($referencedCommentId !== null) {
      $body['referencedCommentId'] = $referencedCommentId;
    }

    self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/comments', $this->imageId), $token, $body));

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function assertNotified(string $token, string $type, string $message): void {
    $items = \array_values(\array_filter(
      $this->rows('/api/notifications?limit=100', $token),
      static fn (array $item): bool => $item['type'] === $type,
    ));

    self::assertCount(1, $items, $type);
    self::assertSame($message, $items[0]['message']);

    $reference = $items[0]['reference'];
    self::assertIsArray($reference);
    $expected = ['id' => $this->imageId, 'fileName' => $this->imageId . '.png', 'type' => 'image'];
    self::assertEquals($expected, \array_intersect_key($reference, $expected));
  }

  #[Test]
  public function aCommentNotifiesTheImageOwner(): void {
    $this->seed();

    $this->comment($this->nonOwnerToken);

    $this->assertNotified($this->ownerToken, 'comment', 'New comment on your image');
  }

  #[Test]
  public function aReplyNotifiesTheAuthorOfTheReferencedComment(): void {
    $this->seed();
    $rootId = $this->comment($this->nonOwnerToken);

    $this->comment($this->ownerToken, $rootId);

    $this->assertNotified($this->nonOwnerToken, 'comment_reply', 'Someone replied to your comment');
  }

  #[Test]
  public function aBookmarkNotifiesTheImageOwner(): void {
    $this->seed();

    self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/bookmark', $this->imageId), $this->nonOwnerToken));

    $this->assertNotified($this->ownerToken, 'added_to_bookmarks', 'Your image was bookmarked');
    self::assertSame(1, $this->countRowsByColumn('notification', 'resource_id', $this->imageId));
  }
}
