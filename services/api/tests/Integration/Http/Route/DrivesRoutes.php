<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

trait DrivesRoutes {
  private string $adminToken = '';
  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->setAccessSettings([]);
    $this->adminToken = $this->bootAdmin();
    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
  }

  private function database(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager->getConnection();
  }

  private function token(string $actor): ?string {
    return ['admin' => $this->adminToken, 'owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken, 'guest' => null][$actor];
  }

  private function image(bool $isPublic = false): string {
    $this->database();

    return $this->uploadImage($this->ownerToken, $isPublic);
  }

  private function collection(string ...$imageIds): string {
    $this->database();
    $collectionId = $this->createCollection($this->ownerToken);

    foreach ($imageIds as $imageId) {
      $this->database();
      $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
    }

    return $collectionId;
  }

  private function tagged(string $name): string {
    $this->database();
    self::assertSame(201, $this->sendJson('POST', '/api/tags', $this->ownerToken, ['name' => $name]));

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  /**
   * @param array<mixed>|null $body
   */
  private function call(string $method, string $path, string $actor = 'owner', ?array $body = null): int {
    $this->database();

    return $this->sendJson($method, $path, $this->token($actor), $body);
  }

  /**
   * @param array<mixed>|null $body
   */
  private function succeed(string $method, string $path, string $actor = 'owner', ?array $body = null): void {
    self::assertContains(
      $this->call($method, $path, $actor, $body),
      [200, 201, 204],
      $method . ' ' . $path . ' failed: ' . $this->content(),
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function answer(string $path, string $actor = 'owner'): array {
    self::assertSame(200, $this->call('GET', $path, $actor), $path . ': ' . $this->content());

    return $this->responsePayload();
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function data(string $path, string $actor = 'owner'): array {
    /** @var list<array<string, mixed>> $data */
    $data = $this->answer($path, $actor)['data'];

    return $data;
  }

  private function content(): string {
    return (string) $this->client->getResponse()->getContent();
  }
}
