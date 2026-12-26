<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Comment;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;

#[Group('sc-1222')]
final class CommentDeliveryTest extends HttpTestCase {
  use DrivesFeedDelivery;

  #[Test]
  public function aCommentAndItsChangesArePublishedPrivatelyOnTheResourceTopic(): void {
    $this->recordFeedPublications();
    $this->createUser('comment-delivery-owner@local.test', 'commentdeliveryowner', self::PASSWORD);
    $this->createUser('comment-delivery-reader@local.test', 'commentdeliveryreader', self::PASSWORD);
    $ownerToken = $this->login('commentdeliveryowner', self::PASSWORD);
    $readerToken = $this->login('commentdeliveryreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $commentId = $this->postComment($readerToken, $imageId, 'first words');
    self::assertContains(
      $this->sendJson('PATCH', $this->commentPath($commentId), $readerToken, ['content' => 'second words']),
      [200, 204],
    );
    self::assertContains($this->sendJson('DELETE', $this->commentPath($commentId), $readerToken), [200, 204]);

    $comments = \array_values(\array_filter(
      $this->publisher->messages,
      static fn (array $message): bool => \str_starts_with($message['topic'], 'comments/'),
    ));
    self::assertSame(
      ['comment_created', 'comment_edited', 'comment_deleted'],
      \array_map(static fn (array $message): mixed => $message['data']['event'], $comments),
    );

    foreach ($comments as $message) {
      self::assertSame('comments/resource/' . $imageId, $message['topic']);
      self::assertTrue($message['private']);
    }
  }
}
