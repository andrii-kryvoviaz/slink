<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class ShortUrlPrefixTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $target = '';
  private string $code = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
  }

  private function bootShare(string $type, bool $published): void {
    $this->bootActors();

    if ($type === 'image') {
      $image = $this->uploadImage($this->ownerToken, true);
      $share = $this->createImageShare($this->ownerToken, $image);
      $this->target = \sprintf('http://localhost/media/%s.png', $image);
    } else {
      $collection = $this->createCollection($this->ownerToken);
      $share = $this->createCollectionShare($this->ownerToken, $collection);
      $this->target = \sprintf('http://localhost/collection/%s', $collection);
    }

    $shareUrl = $this->responsePayload()['shareUrl'];
    self::assertIsString($shareUrl);
    $this->code = \basename($shareUrl);

    if ($published) {
      $this->publishShare($this->ownerToken, $share);
    } else {
      $this->unpublishShare($this->ownerToken, $share);
    }
  }

  #[Test]
  #[TestWith(['image', 'i'])]
  #[TestWith(['image', 'c'])]
  #[TestWith(['collection', 'c'])]
  #[TestWith(['collection', 'i'])]
  #[TestWith(['image', 'v'])]
  #[TestWith(['collection', 'v'])]
  public function publishedShareRedirectsToItsTargetUnderEitherPrefix(string $type, string $prefix): void {
    $this->bootShare($type, true);

    self::assertSame(302, $this->apiRequest('GET', \sprintf('/%s/%s', $prefix, $this->code)));
    self::assertSame($this->target, $this->client->getResponse()->headers->get('location'));
  }

  #[Test]
  #[TestWith(['image', 'c'])]
  #[TestWith(['collection', 'i'])]
  #[TestWith(['image', 'v'])]
  public function unpublishedShareIsNotFoundUnderTheOtherPrefix(string $type, string $prefix): void {
    $this->bootShare($type, false);

    self::assertSame(404, $this->apiRequest('GET', \sprintf('/%s/%s', $prefix, $this->code)));
  }

  #[Test]
  public function unknownCollectionCodeIsNotFound(): void {
    self::assertSame(404, $this->apiRequest('GET', '/c/unknown'));
  }
}
