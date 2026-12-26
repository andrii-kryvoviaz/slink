<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Access;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class CrossCuttingAccessTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $adminToken = '';

  private function bootActors(): void {
    $this->ownerToken = $this->actor('owner');
    $this->adminToken = $this->actor('admin');
  }

  #[Test]
  public function adminHasNoExistenceLeakOnAnotherUsersPrivateImage(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, false);

    $status = $this->apiRequest('GET', \sprintf('/api/image/%s.png', $image), $this->adminToken);
    self::assertSame(404, $status);
    self::assertNotSame(403, $status);
  }

  #[Test]
  public function togglingMediaShareFlagDeniesAnonymousImageShareWith404(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();

    $image = $this->uploadImage($this->ownerToken, false);
    $share = $this->createImageShare($this->ownerToken, $image);
    $this->publishShare($this->ownerToken, $share);

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/image/%s.png', $image)));

    $this->setAccessSettings(['requireAuthForMediaShares' => true]);
    self::assertSame(404, $this->apiRequest('GET', \sprintf('/api/image/%s.png', $image)));
  }

  #[Test]
  #[Group('sc-1723')]
  public function togglingCollectionShareFlagDeniesAnonymousCollectionWith404(): void {
    $this->setAccessSettings(['requireAuthForCollectionShares' => false]);
    $this->bootActors();

    $collection = $this->createCollection($this->ownerToken);
    $image = $this->uploadImage($this->ownerToken, false);
    $this->addImageToCollection($this->ownerToken, $collection, $image);
    $share = $this->createCollectionShare($this->ownerToken, $collection);
    $this->publishShare($this->ownerToken, $share);

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/collections/%s', $collection)));

    $this->setAccessSettings(['requireAuthForCollectionShares' => true]);
    self::assertSame(404, $this->apiRequest('GET', \sprintf('/api/collections/%s', $collection)));
  }

  #[Test]
  public function togglingGuestViewOffDeniesAnonymousListingWith401(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->bootActors();

    self::assertSame(200, $this->apiRequest('GET', '/api/feeds/explore/items'));

    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);
    self::assertSame(401, $this->apiRequest('GET', '/api/feeds/explore/items'));
  }
}
