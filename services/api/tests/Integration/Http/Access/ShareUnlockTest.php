<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Access;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class ShareUnlockTest extends HttpTestCase {
  private string $ownerToken = '';

  /**
   * @return array{0: string, 1: string}
   */
  private function passwordImageShare(): array {
    $image = $this->uploadImage($this->ownerToken, false);
    $share = $this->createImageShare($this->ownerToken, $image);
    $this->setSharePassword($this->ownerToken, $share, self::SHARE_PASSWORD);
    $this->publishShare($this->ownerToken, $share);

    return [$share, $image];
  }

  /**
   * @return array{0: string, 1: string}
   */
  private function passwordCollectionShare(): array {
    $collection = $this->createCollection($this->ownerToken);
    $image = $this->uploadImage($this->ownerToken, false);
    $this->addImageToCollection($this->ownerToken, $collection, $image);
    $share = $this->createCollectionShare($this->ownerToken, $collection);
    $this->setSharePassword($this->ownerToken, $share, self::SHARE_PASSWORD);
    $this->publishShare($this->ownerToken, $share);

    return [$share, $collection];
  }

  #[Test]
  public function anonymousImageShareUnlockIsHiddenWhenMediaShareFlagOn(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => true]);
    $this->ownerToken = $this->actor('owner');
    [$share, $image] = $this->passwordImageShare();

    [$unlockStatus, $cookies] = $this->unlockShare($share, self::SHARE_PASSWORD);
    self::assertSame(404, $unlockStatus);
    self::assertSame(404, $this->requestWithCookies('GET', \sprintf('/api/image/%s.png', $image), $cookies));
  }

  #[Test]
  public function anonymousCollectionShareUnlockIsHiddenWhenFlagOn(): void {
    $this->setAccessSettings(['requireAuthForCollectionShares' => true]);
    $this->ownerToken = $this->actor('owner');
    [$share, $collection] = $this->passwordCollectionShare();

    [$unlockStatus, $cookies] = $this->unlockShare($share, self::SHARE_PASSWORD);
    self::assertSame(404, $unlockStatus);
    self::assertSame(404, $this->requestWithCookies('GET', \sprintf('/api/collections/%s', $collection), $cookies));
  }
}
