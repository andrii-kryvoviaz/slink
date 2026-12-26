<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1216')]
final class ResourceSharesTest extends HttpTestCase {
  #[Test]
  public function theShareListKeepsTheTitleAndCoverOfEachResource(): void {
    $this->createUser('shares-owner@local.test', 'sharesowner', self::PASSWORD);
    $token = $this->login('sharesowner', self::PASSWORD);
    $imageId = $this->uploadImage($token, false);
    $collectionId = $this->createCollection($token);
    $this->addImageToCollection($token, $collectionId, $imageId);
    $this->publishShare($token, $this->createImageShare($token, $imageId));
    $this->publishShare($token, $this->createCollectionShare($token, $collectionId));

    self::assertSame(200, $this->apiRequest('GET', '/api/shares', $token));

    /** @var array{data: list<array{type: string, shareable: array{id: string, name: string, previewUrl: ?string}}>} $payload */
    $payload = $this->responsePayload();
    $shown = [];

    foreach ($payload['data'] as $share) {
      $shown[$share['type']] = [$share['shareable']['id'], $share['shareable']['name'], $share['shareable']['previewUrl']];
    }

    \ksort($shown);
    self::assertSame([
      'collection' => [$collectionId, 'functional-collection', \sprintf('/api/collections/%s/cover', $collectionId)],
      'image' => [$imageId, $imageId . '.png', \sprintf('/media/%s.png', $imageId)],
    ], $shown);
  }
}
