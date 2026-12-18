<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Comment;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class CommentOwnershipTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $authorToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->setAccessSettings([]);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('author@local.test', 'authoruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);

    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->authorToken = $this->login('authoruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
  }

  private function editComment(string $token, string $commentId): int {
    return $this->apiRequest(
      'PATCH',
      \sprintf('/api/comment/%s', $commentId),
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['content' => 'edited content'], JSON_THROW_ON_ERROR),
    );
  }

  private function deleteComment(string $token, string $commentId): int {
    return $this->apiRequest('DELETE', \sprintf('/api/comment/%s', $commentId), $token);
  }

  #[Test]
  public function nonAuthorCannotEditComment(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $commentId = $this->postComment($this->authorToken, $imageId, 'author comment');

    self::assertSame(403, $this->editComment($this->nonOwnerToken, $commentId));
  }

  #[Test]
  public function imageOwnerDeletesCommentOfAnotherUser(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $commentId = $this->postComment($this->authorToken, $imageId, 'author comment');

    self::assertSame(204, $this->deleteComment($this->ownerToken, $commentId));

    $comments = $this->fetchComments($imageId, $this->ownerToken);

    self::assertCount(1, $comments);
    self::assertTrue($comments[0]['isDeleted']);
  }

  #[Test]
  public function nonOwnerCannotDeleteCommentOfAnotherUser(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $commentId = $this->postComment($this->authorToken, $imageId, 'author comment');

    self::assertSame(403, $this->deleteComment($this->nonOwnerToken, $commentId));

    $comments = $this->fetchComments($imageId, $this->ownerToken);

    self::assertCount(1, $comments);
    self::assertFalse($comments[0]['isDeleted']);
  }
}
