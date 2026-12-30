<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\DrivesQueues;
use Tests\Support\VideoFixtures;

trait SharesVideos {
  use DrivesFeeds;
  use DrivesQueues;
  use ReadsAnswers;
  use VideoFixtures;

  private string $ownerId = '';
  private string $ownerToken = '';

  private function bootOwner(): void {
    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
  }

  /**
   * @param array<string, string> $fields
   */
  private function video(string $fixture = 'red.mp4', string $mimeType = 'video/mp4', array $fields = []): string {
    $this->database();
    $id = $this->uploadVideo($this->ownerToken, $this->uploadedVideo($fixture, $mimeType), $fields);
    $this->makePosters();

    return $id;
  }

  /**
   * @return array{string, string}
   */
  private function shared(string $id, string $query = ''): array {
    self::assertSame(201, $this->ask('POST', \sprintf('/api/media/%s/shares%s', $id, $query), $this->ownerToken), $this->answer());
    $payload = $this->responsePayload();
    self::assertSame('video', $payload['type'] ?? null);
    self::assertIsString($payload['shareUrl'] ?? null);
    self::assertMatchesRegularExpression('#^http://localhost/v/[0-9A-Za-z]+$#', $payload['shareUrl']);

    return [$this->extractId($this->answer()), (string) \parse_url($payload['shareUrl'], PHP_URL_PATH)];
  }

  /**
   * @return array{string, string}
   */
  private function published(string $id, string $query = ''): array {
    [$share, $link] = $this->shared($id, $query);
    self::assertSame(204, $this->ask('PUT', \sprintf('/api/share/%s/publish', $share), $this->ownerToken), $this->answer());

    return [$share, $link];
  }

  private function target(string $link): string {
    self::assertSame(302, $this->ask('GET', $link), $link);

    return (string) $this->client->getResponse()->headers->get('Location');
  }

  private function follow(string $link): string {
    $target = $this->target($link);
    self::assertStringStartsWith('http://localhost/media/', $target);

    return '/api' . \substr($target, \strlen('http://localhost'));
  }

  /**
   * @param array<string, string> $server
   */
  private function ask(string $method, string $path, ?string $token = null, array $server = []): int {
    $this->database();

    return $this->apiRequest($method, $path, $token, $server);
  }

  private function assertServes(string $contentType, string $path, ?string $token = null): string {
    self::assertSame(200, $this->ask('GET', $path, $token), $path);
    self::assertSame($contentType, $this->client->getResponse()->headers->get('Content-Type'), $path);

    return $this->client->getInternalResponse()->getContent();
  }
}
