<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Comment;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

final class CommentOwnershipTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $authorToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->setAccessSettings([]);
    $this->ownerToken = $this->actor('owner');
    $this->authorToken = $this->actor('author');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  private function editComment(string $token, string $commentId, string $content = 'edited content'): int {
    return $this->apiRequest(
      'PATCH',
      \sprintf('/api/comment/%s', $commentId),
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['content' => $content], JSON_THROW_ON_ERROR),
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
    self::assertSame('', $comments[0]['content']);
    self::assertSame('[deleted]', $comments[0]['displayContent']);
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

  #[Test]
  #[TestWith(['"', '&quot;'], 'quotes')]
  #[TestWith(['&', '&amp;'], 'ampersands')]
  public function authorEditsAndDeletesACommentFullOfSpecialCharacters(string $character, string $escaped): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $commentId = $this->postComment($this->authorToken, $imageId, \str_repeat($character, 2000));

    self::assertSame(\str_repeat($escaped, 2000), $this->fetchComments($imageId, $this->authorToken)[0]['content']);
    self::assertSame(204, $this->editComment($this->authorToken, $commentId, \str_repeat($character, 1999)), (string) $this->client->getResponse()->getContent());
    self::assertSame(\str_repeat($escaped, 1999), $this->fetchComments($imageId, $this->authorToken)[0]['content']);
    self::assertSame(204, $this->deleteComment($this->authorToken, $commentId));
  }
}
