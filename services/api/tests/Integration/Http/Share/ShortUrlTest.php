<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class ShortUrlTest extends HttpTestCase {
  private string $ownerToken = '';

  private function bootOwner(): void {
    $this->createUser('short-url-owner@local.test', 'shorturlowner', self::PASSWORD);
    $this->ownerToken = $this->login('shorturlowner', self::PASSWORD);
  }

  /**
   * @return array{0: string, 1: string}
   */
  private function imageShare(): array {
    $image = $this->uploadImage($this->ownerToken, false);
    $share = $this->createImageShare($this->ownerToken, $image);

    return [$share, $this->shortPath()];
  }

  private function shortPath(): string {
    $shareUrl = $this->responsePayload()['shareUrl'] ?? '';
    self::assertIsString($shareUrl);

    $path = (string) \parse_url($shareUrl, PHP_URL_PATH);
    self::assertMatchesRegularExpression('#^/[ic]/[^/]+$#', $path);

    return $path;
  }

  #[Test]
  public function publishedShareRedirectsToTarget(): void {
    $this->bootOwner();
    [$share, $path] = $this->imageShare();
    $this->publishShare($this->ownerToken, $share);

    self::assertSame(302, $this->apiRequest('GET', $path));
  }

  #[Test]
  public function unpublishedShareIsNotFound(): void {
    $this->bootOwner();
    [, $path] = $this->imageShare();

    self::assertSame(404, $this->apiRequest('GET', $path));
  }

  #[Test]
  public function republishedThenUnpublishedShareIsNotFound(): void {
    $this->bootOwner();
    [$share, $path] = $this->imageShare();
    $this->publishShare($this->ownerToken, $share);
    $this->unpublishShare($this->ownerToken, $share);

    self::assertSame(404, $this->apiRequest('GET', $path));
  }

  #[Test]
  public function expiredShareIsNotFound(): void {
    $clock = self::mockTime();
    $this->bootOwner();
    [$share, $path] = $this->imageShare();
    $this->publishShare($this->ownerToken, $share);
    $this->setShareExpiration($this->ownerToken, $share, $this->futureIso(1));

    $clock->sleep(2);

    self::assertSame(404, $this->apiRequest('GET', $path));
  }

  #[Test]
  public function passwordProtectedPublishedShareRedirects(): void {
    $this->bootOwner();
    [$share, $path] = $this->imageShare();
    $this->setSharePassword($this->ownerToken, $share, self::SHARE_PASSWORD);
    $this->publishShare($this->ownerToken, $share);

    self::assertSame(302, $this->apiRequest('GET', $path));
  }

  #[Test]
  public function unpublishedCollectionShareIsNotFound(): void {
    $this->bootOwner();
    $collection = $this->createCollection($this->ownerToken);
    $share = $this->createCollectionShare($this->ownerToken, $collection);
    $path = $this->shortPath();
    $this->unpublishShare($this->ownerToken, $share);

    self::assertSame(404, $this->apiRequest('GET', $path));
  }

  #[Test]
  public function unknownCodeIsNotFound(): void {
    self::assertSame(404, $this->apiRequest('GET', '/i/unknown'));
  }
}
