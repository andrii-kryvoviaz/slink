<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Tests\Integration\Http\DrivesQueues;

trait DrivesMedia {
  use DrivesQueues;

  private string $adminToken = '';
  private string $ownerId = '';
  private string $ownerToken = '';
  private string $readerToken = '';
  private string $tagId = '';
  private string $collectionId = '';

  private function bootParties(): void {
    $this->setAccessSettings([]);
    $this->saveSettings('media', ['maxSize' => '5M', 'enableLicensing' => true]);
    $this->adminToken = $this->bootAdmin();
    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->readerToken = $this->login('nonowneruser', self::PASSWORD);
    $this->tagId = $this->tag('attached');
    $this->collectionId = $this->createCollection($this->ownerToken);
  }

  private function tag(string $name): string {
    self::assertSame(201, $this->call('POST', '/api/tags', $this->ownerToken, ['name' => $name]), $this->failure());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function furnished(): string {
    $this->forget();
    $id = $this->uploadImage($this->ownerToken, true);

    $this->succeed('POST', \sprintf('/api/media/%s/tags/%s', $id, $this->tagId), $this->ownerToken);
    $this->succeed('POST', \sprintf('/api/feeds/%s/items', $this->collectionId), $this->ownerToken, ['resourceIds' => [$id]]);
    $this->succeed('POST', \sprintf('/api/media/%s/shares', $id), $this->ownerToken);
    $this->succeed('POST', \sprintf('/api/media/%s/bookmark', $id), $this->readerToken);

    $this->forget();
    $commentId = $this->postComment($this->readerToken, $id, 'first');
    $this->forget();
    $this->postComment($this->ownerToken, $id, 'reply', $commentId);

    $this->storage()->cache()->write(self::variant($this->file($id)), 'variant');

    return $id;
  }

  /**
   * @return array{media: int, file: bool, cache: bool, share: int, bookmark: int, notification: int, tag: int, item: int}
   */
  private function kept(string $id, Key $file): array {
    return [
      'media' => $this->countRowsByColumn('media', 'uuid', $id),
      'file' => $this->storage()->images()->has($file),
      'cache' => $this->storage()->cache()->has(self::variant($file)),
      'share' => $this->countRowsByColumn('share', 'resource_id', $id),
      'bookmark' => $this->countRowsByColumn('bookmark', 'resource_id', $id),
      'notification' => $this->countRowsByColumn('notification', 'resource_id', $id),
      'tag' => $this->countRowsByColumn('resource_tag', 'resource_id', $id),
      'item' => $this->countRowsByColumn('item', 'resource_id', $id),
    ];
  }

  private function assertEveryPartIsThere(string $id, Key $file): void {
    foreach ($this->kept($id, $file) as $part => $value) {
      self::assertNotEmpty($value, $part . ' was never there');
    }
  }

  /**
   * @return array{media: int, file: bool, cache: bool, share: int, bookmark: int, notification: int, tag: int, item: int}
   */
  private static function nothing(bool $file = false): array {
    return [
      'media' => 0,
      'file' => $file,
      'cache' => false,
      'share' => 0,
      'bookmark' => 0,
      'notification' => 0,
      'tag' => 0,
      'item' => 0,
    ];
  }

  /**
   * @return array{media: int, file: bool, cache: bool, share: int, bookmark: int, notification: int, tag: int, item: int}
   */
  private static function orphaned(): array {
    return \array_replace(self::nothing(file: true), ['cache' => true]);
  }

  /**
   * @param array<string, int|bool> $parts
   * @return array<string, int|bool>
   */
  private static function without(array $parts, string ...$names): array {
    return \array_diff_key($parts, \array_flip($names));
  }

  /**
   * @param array<string, int|bool> $parts
   * @return array<string, int|bool>
   */
  private static function consumed(array $parts): array {
    return self::without($parts, 'bookmark', 'notification', 'tag', 'item');
  }

  private function file(string $id): Key {
    $name = $this->column($id, 'file_name');
    self::assertIsString($name);

    return Key::parse($name);
  }

  private static function variant(Key $file): Key {
    return $file->variant('pinned');
  }

  private function column(string $id, string $column): mixed {
    return $this->database()->fetchOne(\sprintf('SELECT %s FROM media WHERE uuid = ?', $column), [$id]);
  }

  private function remove(string $way, string $id, bool $preserveOnDisk = false): void {
    $body = ['preserveOnDisk' => $preserveOnDisk];

    match ($way) {
      'owner' => $this->succeed('DELETE', '/api/media/' . $id, $this->ownerToken, $body),
      'admin' => $this->succeed('DELETE', '/api/admin/media/' . $id, $this->adminToken, $body),
      'batch' => $this->succeed('POST', '/api/media/batch/delete', $this->ownerToken, $body + ['ids' => [$id]]),
      default => self::fail('Unknown way to delete ' . $way),
    };
  }

  /**
   * @param array<mixed>|null $body
   */
  private function call(string $method, string $path, string $token, ?array $body = null): int {
    $this->forget();

    return $this->sendJson($method, $path, $token, $body);
  }

  /**
   * @param array<mixed>|null $body
   */
  private function succeed(string $method, string $path, string $token, ?array $body = null): void {
    self::assertContains(
      $this->call($method, $path, $token, $body),
      [200, 201, 204],
      $method . ' ' . $path . ' failed: ' . $this->failure(),
    );
  }

  private function failure(): string {
    return (string) $this->client->getResponse()->getContent();
  }

  private function forget(): void {
    $this->entities()->clear();
  }

  private function database(): Connection {
    return $this->entities()->getConnection();
  }

  private function entities(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }

  private function storage(): StorageInterface {
    /** @var StorageInterface $storage */
    $storage = static::getContainer()->get(StorageInterface::class);

    return $storage;
  }
}
