<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1026')]
final class RequestedFormatTest extends HttpTestCase {
  private const array ANSWERS = [
    'png' => 'image/png',
    'PNG' => 'image/png',
    'jpg' => 'image/jpeg',
    'JPG' => 'image/jpeg',
    'webp' => 'image/webp',
    'mp4' => 'image/png',
    'foo' => 'image/png',
  ];

  #[Test]
  #[TestWith(['public'])]
  #[TestWith(['collection'])]
  public function anImageIsConvertedOnlyForAKnownImageExtension(string $route): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $owner = $this->actor('owner');
    $nonOwner = $this->actor('nonOwner');
    $address = $this->address($route, $owner, $this->uploadImage($owner, true));

    foreach (self::ANSWERS as $extension => $mimeType) {
      $status = $this->apiRequest('GET', $address . '.' . $extension, $nonOwner);

      self::assertSame(200, $status, $extension);
      self::assertSame($mimeType, $this->client->getResponse()->headers->get('Content-Type'), $extension);
      $body = $this->client->getInternalResponse()->getContent();
      self::assertSame($mimeType, new \finfo(FILEINFO_MIME_TYPE)->buffer($body), $extension);
    }
  }

  private function address(string $route, string $token, string $id): string {
    if ($route === 'public') {
      return '/api/media/public/' . $id;
    }

    $collectionId = $this->createCollection($token);
    $this->addImageToCollection($token, $collectionId, $id);
    $this->publishShare($token, $this->createCollectionShare($token, $collectionId));

    return \sprintf('/api/media/collection/%s/items/%s', $collectionId, $id);
  }
}
