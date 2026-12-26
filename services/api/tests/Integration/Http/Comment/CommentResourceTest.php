<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Comment;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class CommentResourceTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  /**
   * @param array<string, bool> $settings
   */
  private function bootActors(array $settings = []): void {
    $this->setAccessSettings($settings);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);

    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
  }

  private function path(string $id): string {
    return \sprintf('/api/media/%s/comments', $id);
  }

  private function comment(string $imageId, ?string $token, string $content, ?string $referencedCommentId = null): int {
    $body = ['content' => $content];

    if ($referencedCommentId !== null) {
      $body['referencedCommentId'] = $referencedCommentId;
    }

    return $this->sendJson('POST', $this->path($imageId), $token, $body);
  }

  /**
   * @return list<mixed>
   */
  private function contents(string $imageId, ?string $token = null): array {
    return \array_column($this->rows($this->path($imageId), $token), 'text');
  }

  private function sharedCollectionWith(string $imageId): string {
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
    $shareId = $this->createCollectionShare($this->ownerToken, $collectionId);
    $this->publishShare($this->ownerToken, $shareId);

    return $shareId;
  }

  #[Test]
  public function nonOwnerCommentsOnAPublicImageAndReadsItsComments(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(201, $this->comment($imageId, $this->nonOwnerToken, 'first'));

    self::assertSame(['first'], $this->contents($imageId, $this->nonOwnerToken));
    self::assertSame(1, $this->countRowsByColumn('comment', 'resource_id', $imageId));
  }

  #[Test]
  #[TestWith([true, 200])]
  #[TestWith([false, 404])]
  public function aGuestReadsCommentsOnlyWhenGuestViewingIsAllowed(bool $allowed, int $status): void {
    $this->bootActors(['allowUnauthenticatedAccess' => $allowed]);
    $imageId = $this->uploadImage($this->ownerToken, true);
    self::assertSame(201, $this->comment($imageId, $this->nonOwnerToken, 'first'));

    self::assertSame($status, $this->sendJson('GET', $this->path($imageId)));
    self::assertSame(401, $this->comment($imageId, null, 'guest'));
    self::assertSame(1, $this->countRowsByColumn('comment', 'resource_id', $imageId));
  }

  #[Test]
  public function aPrivateImageRefusesCommentsToANonOwner(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    self::assertSame(201, $this->comment($imageId, $this->ownerToken, 'own'));

    self::assertSame(404, $this->sendJson('GET', $this->path($imageId), $this->nonOwnerToken));
    self::assertSame(404, $this->comment($imageId, $this->nonOwnerToken, 'refused'));
    self::assertSame(['own'], $this->contents($imageId, $this->ownerToken));
  }

  #[Test]
  public function aPrivateImageOpensItsCommentsThroughASharedCollection(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->sharedCollectionWith($imageId);

    self::assertSame(201, $this->comment($imageId, $this->nonOwnerToken, 'through the collection'));
    self::assertSame(['through the collection'], $this->contents($imageId, $this->nonOwnerToken));
  }

  #[Test]
  public function aPublicImageInALockedCollectionOpensItsCommentsWithoutThePassword(): void {
    $this->bootActors(['allowUnauthenticatedAccess' => true]);
    $imageId = $this->uploadImage($this->ownerToken, true);
    $shareId = $this->sharedCollectionWith($imageId);
    $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);

    self::assertSame(201, $this->comment($imageId, $this->nonOwnerToken, 'open'));
    self::assertSame(['open'], $this->contents($imageId, $this->nonOwnerToken));
    self::assertSame(['open'], $this->contents($imageId));
  }

  #[Test]
  public function aReplyReferringToAnotherImageIsRefused(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $otherId = $this->uploadImage($this->ownerToken, true);
    self::assertSame(201, $this->comment($imageId, $this->nonOwnerToken, 'root'));
    $rootId = $this->extractId((string) $this->client->getResponse()->getContent());
    self::assertSame(201, $this->comment($imageId, $this->ownerToken, 'reply', $rootId));

    self::assertSame(400, $this->comment($otherId, $this->nonOwnerToken, 'crossed', $rootId));

    $error = $this->responsePayload()['error'];
    self::assertIsArray($error);
    self::assertSame('Slink.Comment.Domain.Exception.InvalidReferenceException', $error['title'] ?? null);
    self::assertSame(['referencedCommentId'], $this->violatedProperties());
    self::assertSame(0, $this->countRowsByColumn('comment', 'resource_id', $otherId));
    self::assertSame(2, $this->countRowsByColumn('comment', 'resource_id', $imageId));
    self::assertSame(0, $this->countRowsByColumn('notification', 'resource_id', $otherId));
  }
}
