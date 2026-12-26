<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesListing;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class MediaAddressTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->allowGuestView(true);
    $this->ownerId = $this->createUser('media-address-owner@local.test', 'mediaaddressowner', self::PASSWORD);
    $this->createUser('media-address-non-owner@local.test', 'mediaaddressnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('mediaaddressowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('mediaaddressnonowner', self::PASSWORD);
  }

  private function allowGuestView(bool $allowed): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => $allowed, 'requireAuthForCollectionShares' => false]);
  }

  private function image(bool $isPublic): string {
    $this->database();

    return $this->uploadImage($this->ownerToken, $isPublic);
  }

  /**
   * @return array{string, string}
   */
  private function sharedCollection(string $imageId): array {
    $this->database();
    $collectionId = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $collectionId, $imageId);
    $this->database();
    $shareId = $this->createCollectionShare($this->ownerToken, $collectionId);
    $this->publishShare($this->ownerToken, $shareId);
    $this->database();

    return [$collectionId, $shareId];
  }

  private function close(string $shareId, string $barrier): void {
    if ($barrier === 'password') {
      $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);

      return;
    }

    $this->setShareExpiration($this->ownerToken, $shareId, $this->futureIso(1));
    self::mockTime('+2 seconds');
  }

  private function assertAnswers(string $path, ?string $token): void {
    $this->database();

    self::assertSame(200, $this->sendJson('GET', $path, $token), $path);
  }

  private function scoped(string $collectionId, string $imageId): string {
    return \sprintf('/api/media/collection/%s/items/%s.png', $collectionId, $imageId);
  }

  /**
   * @return array<string, mixed>
   */
  private function single(string $imageId, ?string $token): array {
    $this->database();

    return $this->read('/api/media/' . $imageId, $token);
  }

  private function address(string $collectionId, string $imageId): string {
    return \sprintf('/api/feeds/%s/items/%s', $collectionId, $imageId);
  }

  /**
   * @return array<string, mixed>
   */
  private function item(string $collectionId, string $imageId, ?string $token): array {
    $this->database();

    return $this->read($this->address($collectionId, $imageId), $token);
  }

  #[Test]
  public function aGuestWhoMayNotOpenPublicImagesGetsTheAddressOfTheSharedCollection(): void {
    $this->allowGuestView(false);
    $imageId = $this->image(true);
    [$collectionId] = $this->sharedCollection($imageId);
    $scoped = $this->scoped($collectionId, $imageId);

    $rows = $this->listing(\sprintf('/api/feeds/%s/items', $collectionId))['data'];

    self::assertCount(1, $rows);
    self::assertIsArray($rows[0]['resource']);
    $this->assertImageResource($rows[0]['resource'], $imageId, $this->ownerId, true, $scoped);
    $this->assertImageResource(
      $this->item($collectionId, $imageId, null),
      $imageId,
      $this->ownerId,
      true,
      $scoped,
    );
    self::assertSame(401, $this->sendJson('GET', \sprintf('/api/media/public/%s.png', $imageId)));
    $this->assertAnswers($scoped, null);
  }

  #[Test]
  public function aSignedInViewerGetsThePublicAddressWhenGuestsMayNotOpenPublicImages(): void {
    $this->allowGuestView(false);
    $imageId = $this->image(true);
    [$collectionId] = $this->sharedCollection($imageId);

    $rows = $this->listing(\sprintf('/api/feeds/%s/items', $collectionId), $this->nonOwnerToken)['data'];

    self::assertCount(1, $rows);
    self::assertIsArray($rows[0]['resource']);
    $this->assertImageResource($rows[0]['resource'], $imageId, $this->ownerId, true);
    $this->assertImageResource($this->single($imageId, $this->nonOwnerToken), $imageId, $this->ownerId, true);
  }

  #[Test]
  #[TestWith(['password', 'guest'])]
  #[TestWith(['password', 'nonOwner'])]
  #[TestWith(['expiration', 'guest'])]
  public function aPublicImageIsReadWhateverCollectionHoldsIt(string $barrier, string $viewer): void {
    self::mockTime();
    $imageId = $this->image(true);
    [, $shareId] = $this->sharedCollection($imageId);
    $this->close($shareId, $barrier);
    $token = ['guest' => null, 'nonOwner' => $this->nonOwnerToken][$viewer];

    $this->assertImageResource($this->single($imageId, $token), $imageId, $this->ownerId, true);
  }

  #[Test]
  #[TestWith(['password'])]
  #[TestWith(['expiration'])]
  public function aPrivateImageOpensThroughTheNamedCollectionWhileAnotherIsClosed(string $barrier): void {
    self::mockTime();
    $imageId = $this->image(false);
    [, $closedShareId] = $this->sharedCollection($imageId);
    [$openCollectionId] = $this->sharedCollection($imageId);
    $this->close($closedShareId, $barrier);
    $scoped = $this->scoped($openCollectionId, $imageId);

    $this->assertImageResource(
      $this->item($openCollectionId, $imageId, null),
      $imageId,
      $this->ownerId,
      false,
      $scoped,
    );
    $this->assertAnswers($scoped, null);
  }

  #[Test]
  #[TestWith(['password', true])]
  #[TestWith(['password', false])]
  #[TestWith(['expiration', true])]
  #[TestWith(['expiration', false])]
  public function theCommentsPassOverAClosedCollectionForAnOpenOne(string $barrier, bool $closedFirst): void {
    self::mockTime();
    $imageId = $this->image(false);
    $collections = [$this->sharedCollection($imageId), $this->sharedCollection($imageId)];

    if (!$closedFirst) {
      $collections = \array_reverse($collections);
    }

    [[, $closedShareId]] = $collections;
    $this->close($closedShareId, $barrier);

    $this->assertAnswers(\sprintf('/api/media/%s/comments', $imageId), null);
  }

  #[Test]
  #[TestWith(['guest', 'open'])]
  #[TestWith(['nonOwner', 'open'])]
  #[TestWith(['guest', 'password'])]
  #[TestWith(['nonOwner', 'password'])]
  #[TestWith(['guest', 'expiration'])]
  #[TestWith(['nonOwner', 'expiration'])]
  public function aPrivateImageStaysClosedAtItsOwnAddress(string $viewer, string $barrier): void {
    self::mockTime();
    $imageId = $this->image(false);
    [$collectionId, $shareId] = $this->sharedCollection($imageId);

    if ($barrier !== 'open') {
      $this->close($shareId, $barrier);
    }

    $token = ['guest' => null, 'nonOwner' => $this->nonOwnerToken][$viewer];
    $this->database();

    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s?collection=%s', $imageId, $collectionId), $token));
    self::assertSame(404, $this->sendJson('GET', '/api/media/' . $imageId, $token));
    self::assertStringNotContainsString($collectionId, (string) $this->client->getResponse()->getContent());
    self::assertStringNotContainsString($shareId, (string) $this->client->getResponse()->getContent());
  }

  #[Test]
  public function aPublicImageStaysClosedToAGuestWhoMayNotOpenPublicImages(): void {
    $this->allowGuestView(false);
    $imageId = $this->image(true);
    $this->sharedCollection($imageId);
    $this->database();

    self::assertSame(401, $this->sendJson('GET', '/api/media/' . $imageId));
  }

  #[Test]
  #[TestWith(['guest'])]
  #[TestWith(['nonOwner'])]
  public function aPrivateImageOpensThroughTheCollectionNamedInTheRequest(string $viewer): void {
    $imageId = $this->image(false);
    $this->sharedCollection($imageId);
    [$collectionId] = $this->sharedCollection($imageId);
    $token = ['guest' => null, 'nonOwner' => $this->nonOwnerToken][$viewer];

    $this->assertImageResource(
      $this->item($collectionId, $imageId, $token),
      $imageId,
      $this->ownerId,
      false,
      $this->scoped($collectionId, $imageId),
    );
  }

  #[Test]
  #[TestWith(['password'])]
  #[TestWith(['expiration'])]
  #[TestWith(['unpublished'])]
  #[TestWith(['elsewhere'])]
  #[TestWith(['unknown'])]
  public function theCollectionNamedInTheRequestAnswersLikeItsItemRoute(string $barrier): void {
    self::mockTime();
    $imageId = $this->image(false);
    [$collectionId, $shareId] = $this->sharedCollection($imageId);
    $this->sharedCollection($imageId);

    if ($barrier === 'elsewhere') {
      [$collectionId] = $this->sharedCollection($this->image(false));
    } elseif ($barrier === 'unknown') {
      $collectionId = self::UNKNOWN_ID;
    } elseif ($barrier === 'unpublished') {
      $this->unpublishShare($this->ownerToken, $shareId);
    } else {
      $this->close($shareId, $barrier);
    }

    $this->database();
    $status = $this->sendJson('GET', $this->scoped($collectionId, $imageId));

    self::assertNotSame(200, $status);
    self::assertSame($status, $this->sendJson('GET', $this->address($collectionId, $imageId)));
  }

  #[Test]
  #[TestWith(['password', 423])]
  #[TestWith(['expiration', 410])]
  #[TestWith(['unpublished', 404])]
  #[TestWith(['missing', 404])]
  public function aRefusalThroughANamedCollectionNeverAsksAGuestToSignIn(string $barrier, int $status): void {
    self::mockTime();
    $this->allowGuestView(false);
    $imageId = $this->image(false);
    [$collectionId, $shareId] = $this->sharedCollection($imageId);

    if ($barrier === 'missing') {
      $imageId = self::UNKNOWN_ID;
    } elseif ($barrier === 'unpublished') {
      $this->unpublishShare($this->ownerToken, $shareId);
    } else {
      $this->close($shareId, $barrier);
    }

    $this->database();

    self::assertSame($status, $this->sendJson('GET', $this->scoped($collectionId, $imageId)));
    self::assertSame($status, $this->sendJson('GET', $this->address($collectionId, $imageId)));
  }

  #[Test]
  public function theOwnerReadsAnImageWhateverCollectionTheRequestNames(): void {
    $imageId = $this->image(false);
    [$collectionId] = $this->sharedCollection($imageId);
    $direct = \sprintf('/api/media/%s.png', $imageId);

    $this->assertImageResource($this->single($imageId, $this->ownerToken), $imageId, $this->ownerId, false, $direct);
    $this->assertImageResource(
      $this->item($collectionId, $imageId, $this->ownerToken),
      $imageId,
      $this->ownerId,
      false,
      $direct,
    );
  }
}
