<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class CommentRouteTest extends HttpTestCase {
  use DrivesRoutes;

  private function path(string $imageId, string $commentId): string {
    return \sprintf('/api/media/%s/comments/%s', $imageId, $commentId);
  }

  /**
   * @return array{string, string}
   */
  private function commented(): array {
    $this->bootActors();
    $image = $this->image(true);
    $this->database();

    return [$image, $this->postComment($this->nonOwnerToken, $image, 'first words')];
  }

  /**
   * @return array<string, mixed>
   */
  private function only(string $imageId): array {
    $this->database();
    $comments = $this->fetchComments($imageId, $this->ownerToken);
    self::assertCount(1, $comments);

    return $comments[0];
  }

  #[Test]
  public function theAuthorEditsAndDeletesACommentUnderItsResource(): void {
    [$image, $comment] = $this->commented();

    self::assertSame(204, $this->call('PATCH', $this->path($image, $comment), 'nonOwner', ['content' => 'second words']), $this->content());
    self::assertSame('second words', $this->only($image)['text']);
    self::assertTrue($this->only($image)['isEdited']);

    self::assertSame(204, $this->call('DELETE', $this->path($image, $comment), 'nonOwner'), $this->content());
    self::assertTrue($this->only($image)['isDeleted']);
  }

  #[Test]
  public function theResourceOwnerDeletesButDoesNotEditTheCommentOfAnother(): void {
    [$image, $comment] = $this->commented();

    self::assertSame(403, $this->call('PATCH', $this->path($image, $comment), 'owner', ['content' => 'taken over']), $this->content());
    self::assertSame('first words', $this->only($image)['text']);
    self::assertSame(204, $this->call('DELETE', $this->path($image, $comment)), $this->content());
    self::assertTrue($this->only($image)['isDeleted']);
  }

  #[Test]
  #[TestWith(['PATCH'])]
  #[TestWith(['DELETE'])]
  public function aGuestChangesNoComment(string $method): void {
    [$image, $comment] = $this->commented();

    self::assertSame(401, $this->call($method, $this->path($image, $comment), 'guest', ['content' => 'from nobody']), $this->content());
    self::assertSame('first words', $this->only($image)['text']);
  }

  #[Test]
  #[TestWith(['PATCH'])]
  #[TestWith(['DELETE'])]
  public function aCommentIsNotFoundUnderAnotherResource(string $method): void {
    [$image, $comment] = $this->commented();
    $other = $this->image(true);
    $collection = $this->collection();
    $body = ['content' => 'elsewhere'];

    foreach ([$this->path($other, $comment), \sprintf('/api/collections/%s/comments/%s', $collection, $comment)] as $path) {
      self::assertSame(404, $this->call($method, $path, 'nonOwner', $body), $path);
    }

    self::assertSame('first words', $this->only($image)['text']);
    self::assertFalse($this->only($image)['isDeleted']);
    $this->succeed($method, $this->path($image, $comment), 'nonOwner', $body);
  }
}
