<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;

trait SeedsRows {
  private const string seededAt = '2025-01-01 00:00:00';

  private function seedUser(Connection $connection, string $id, string $name): void {
    $connection->insert('"user"', [
      'uuid' => $id,
      'email' => $name . '@local.test',
      'username' => $name,
      'password' => 'legacy-hash',
      'display_name' => $name,
      'created_at' => self::seededAt,
      'status' => 'active',
    ]);
  }

  private function seedImage(Connection $connection, string $id, ?string $userId): void {
    $connection->insert('image', [
      'uuid' => $id,
      'user_id' => $userId,
      'file_name' => $id . '.png',
      'description' => 'legacy',
      'is_public' => 0,
      'created_at' => self::seededAt,
      'views' => 0,
      'size' => 100,
      'mime_type' => 'image/png',
      'width' => 10,
      'height' => 10,
    ]);
  }

  private function seedTag(Connection $connection, string $id, string $userId, ?string $parentId = null): void {
    $connection->insert('tag', [
      'uuid' => $id,
      'user_id' => $userId,
      'parent_id' => $parentId,
      'name' => $id,
      'path' => '#' . $id,
    ]);
  }

  private function seedCollection(Connection $connection, string $id, string $userId): void {
    $connection->insert('collection', [
      'uuid' => $id,
      'user_id' => $userId,
      'name' => 'Legacy',
      'description' => '',
      'created_at' => self::seededAt,
    ]);
  }

  private function seedItem(Connection $connection, string $id, string $collectionId, string $imageId): void {
    $connection->insert('collection_item', [
      'uuid' => $id,
      'collection_id' => $collectionId,
      'item_id' => $imageId,
      'item_type' => 'image',
      'position' => 1,
      'added_at' => self::seededAt,
    ]);
  }

  private function seedComment(
    Connection $connection,
    string $id,
    string $imageId,
    string $userId,
    ?string $referencedCommentId = null,
  ): void {
    $connection->insert('comment', [
      'uuid' => $id,
      'referenced_comment_id' => $referencedCommentId,
      'image_id' => $imageId,
      'user_id' => $userId,
      'content' => 'legacy comment',
      'created_at' => self::seededAt,
    ]);
  }

  private function seedBookmark(Connection $connection, string $id, string $userId, string $imageId): void {
    $connection->insert('bookmark', [
      'uuid' => $id,
      'user_id' => $userId,
      'image_id' => $imageId,
      'created_at' => self::seededAt,
    ]);
  }

  private function seedNotification(
    Connection $connection,
    string $id,
    string $userId,
    string $imageId,
    ?string $actorId = null,
    ?string $commentId = null,
  ): void {
    $connection->insert('notification', [
      'uuid' => $id,
      'user_id' => $userId,
      'reference_id' => $imageId,
      'related_comment_id' => $commentId,
      'actor_id' => $actorId,
      'type' => 'comment',
      'created_at' => self::seededAt,
      'is_read' => 0,
    ]);
  }

  private function seedShare(Connection $connection, string $id, string $imageId): void {
    $connection->insert('share', [
      'uuid' => $id,
      'target_url' => '/image/' . $imageId,
      'created_at' => self::seededAt,
      'shareable_id' => $imageId,
      'shareable_type' => 'image',
      'is_published' => 1,
    ]);
  }
}
