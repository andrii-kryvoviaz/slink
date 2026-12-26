<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Persistence;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-2140')]
#[Group('sc-1220')]
final class ImageCascadeTest extends HttpTestCase {
  private string $adminToken = '';
  private string $ownerId = '';
  private string $ownerToken = '';
  private string $readerToken = '';

  #[Test]
  public function deletingATaggedAndCommentedImageLeavesNoCommentOrTagLinkForIt(): void {
    $this->bootParties();
    $tagId = $this->createTag($this->ownerToken, 'cascade');
    $deleted = $this->taggedAndCommentedImage($tagId);
    $kept = $this->taggedAndCommentedImage($tagId);

    $status = $this->apiRequest('DELETE', \sprintf('/api/image/%s', $deleted), $this->ownerToken);

    self::assertContains($status, [200, 204], 'Delete failed: ' . (string) $this->client->getResponse()->getContent());
    self::assertSame(0, $this->countRowsByColumn('comment', 'image_id', $deleted));
    self::assertSame(0, $this->countRowsByColumn('resource_tag', 'resource_id', $deleted));
    self::assertSame(2, $this->countRowsByColumn('comment', 'image_id', $kept));
    self::assertSame(1, $this->countRowsByColumn('resource_tag', 'resource_id', $kept));
  }

  #[Test]
  public function purgingTheOwnerOfATaggedAndCommentedImageLeavesNoCommentOrTagLinkForIt(): void {
    $this->bootParties();
    $imageId = $this->taggedAndCommentedImage($this->createTag($this->ownerToken, 'cascade'));

    $status = $this->apiRequest('DELETE', '/api/user/' . $this->ownerId, $this->adminToken);

    self::assertSame(204, $status, 'Purge failed: ' . (string) $this->client->getResponse()->getContent());
    self::assertSame(0, $this->countRowsByColumn('image', 'uuid', $imageId));
    self::assertSame(0, $this->countRowsByColumn('comment', 'image_id', $imageId));
    self::assertSame(0, $this->countRowsByColumn('resource_tag', 'resource_id', $imageId));
  }

  private function bootParties(): void {
    $this->setAccessSettings([]);
    $this->adminToken = $this->bootAdmin();
    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->readerToken = $this->login('nonowneruser', self::PASSWORD);
  }

  private function taggedAndCommentedImage(string $tagId): string {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $status = $this->apiRequest('POST', \sprintf('/api/images/%s/tags/%s', $imageId, $tagId), $this->ownerToken);
    self::assertContains($status, [200, 201, 204], 'Tag image failed: ' . (string) $this->client->getResponse()->getContent());

    $commentId = $this->postComment($this->readerToken, $imageId, 'first');
    $this->postComment($this->ownerToken, $imageId, 'reply', $commentId);
    self::assertSame(1, $this->countRowsByColumn('resource_tag', 'resource_id', $imageId));

    return $imageId;
  }
}
