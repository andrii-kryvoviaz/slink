<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class ShareRouteTest extends HttpTestCase {
  use DrivesRoutes;

  private const array CREATED_KEYS = ['shareId', 'shareUrl', 'type', 'created', 'expiresAt', 'requiresPassword'];

  private function publishedShare(string $resource): string {
    $this->database();
    self::assertSame(201, $this->call('POST', $resource . '/shares'), $this->content());
    $share = $this->extractId($this->content());
    $this->succeed('PUT', \sprintf('/api/share/%s/publish', $share));

    return $share;
  }

  #[Test]
  #[TestWith(['media', 'image', 'i', 404])]
  #[TestWith(['collections', 'collection', 'c', 404])]
  public function onlyTheOwnerSharesAResource(string $segment, string $type, string $prefix, int $refusal): void {
    $this->bootActors();
    $image = $this->image();
    $resources = ['media' => $image, 'collections' => $this->collection($image)];
    $path = \sprintf('/api/%s/%s/shares', $segment, $resources[$segment]);

    self::assertSame(401, $this->call('POST', $path, 'guest'), $this->content());
    self::assertSame($refusal, $this->call('POST', $path, 'nonOwner'), $this->content());
    self::assertSame(201, $this->call('POST', $path), $this->content());
    $created = $this->responsePayload();
    self::assertSame(self::CREATED_KEYS, \array_keys($created));
    self::assertSame($type, $created['type']);
    self::assertIsString($created['shareUrl']);
    self::assertStringStartsWith('http://localhost/' . $prefix . '/', $created['shareUrl']);
  }

  #[Test]
  public function sharingTheSameResourceAgainReturnsItsShare(): void {
    $this->bootActors();
    $path = \sprintf('/api/media/%s/shares', $this->image());

    self::assertSame(201, $this->call('POST', $path), $this->content());
    $share = $this->extractId($this->content());
    self::assertSame(200, $this->call('POST', $path), $this->content());
    self::assertSame($share, $this->responsePayload()['shareId']);
    self::assertFalse($this->responsePayload()['created']);
  }

  #[Test]
  public function theSharesOfAResourceAreReadUnderIt(): void {
    $this->bootActors();
    $first = $this->image();
    $second = $this->image();
    $collection = $this->collection($first);
    $firstShare = $this->publishedShare('/api/media/' . $first);
    $secondShare = $this->publishedShare('/api/media/' . $second);
    $collectionShare = $this->publishedShare('/api/collections/' . $collection);

    foreach ([
      '/api/media/' . $first => [$firstShare],
      '/api/media/' . $second => [$secondShare],
      '/api/collections/' . $collection => [$collectionShare],
    ] as $resource => $expected) {
      $payload = $this->answer($resource . '/shares');
      self::assertSame(1, $payload['meta']['total'] ?? null, $resource);
      self::assertSame($expected, \array_column($this->data($resource . '/shares'), 'shareId'), $resource);
    }

    self::assertSame([], $this->data(\sprintf('/api/media/%s/shares', $first), 'nonOwner'));
    self::assertSame(401, $this->call('GET', \sprintf('/api/media/%s/shares', $first), 'guest'));
  }

  #[Test]
  public function myShareListIgnoresTheOldScopeParameters(): void {
    $this->bootActors();
    $first = $this->image();
    $second = $this->image();
    $shares = [$this->publishedShare('/api/media/' . $first), $this->publishedShare('/api/media/' . $second)];

    foreach ([
      \sprintf('shareableId=%s&shareableType=image', $first),
      'shareableId=' . $second,
      'shareableType=collection',
    ] as $query) {
      self::assertEqualsCanonicalizing($shares, \array_column($this->data('/api/shares?' . $query), 'shareId'), $query);
    }
  }
}
