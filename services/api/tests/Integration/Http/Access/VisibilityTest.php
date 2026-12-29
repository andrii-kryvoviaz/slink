<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Infrastructure\Security\Voter\ExploreVoter;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\Voter\AccessTestCase;
use Tests\Support\VisibilitySeams;

#[Group('sc-1711')]
#[Group('sc-1227')]
final class VisibilityTest extends AccessTestCase {
  use VisibilitySeams;

  /**
   * @return iterable<string, array{0: string, 1: string, 2: string, 3: int, 4: int}>
   */
  public static function publicChecks(): iterable {
    yield 'image by id' => ['guest', 'GET', '/api/media/%s', 200, 404];
    yield 'image content' => ['guest', 'GET', '/api/media/public/%s.png', 200, 404];
    yield 'thumbnail' => ['guest', 'GET', '/api/media/public/%s/thumbnail', 200, 404];
    yield 'comment list' => ['guest', 'GET', '/api/media/%s/comments', 200, 404];
    yield 'comment' => ['nonOwner', 'POST', '/api/media/%s/comments', 201, 404];
    yield 'bookmark' => ['nonOwner', 'POST', '/api/media/%s/bookmark', 201, 400];
    yield 'bookmark status' => ['nonOwner', 'GET', '/api/media/%s/bookmark/status', 200, 404];
  }

  /**
   * @return iterable<string, array{0: string}>
   */
  public static function guestWrites(): iterable {
    yield 'comment' => ['/api/media/%s/comments'];
    yield 'bookmark' => ['/api/media/%s/bookmark'];
  }

  #[Test]
  #[DataProvider('publicChecks')]
  public function aPublicImageIsOpenAndAPrivateOneIsRefused(string $actor, string $method, string $path, int $open, int $refused): void {
    $this->bootActors();
    $public = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);

    self::assertSame($open, $this->statusOf($actor, $method, $path, $public));
    self::assertSame($refused, $this->statusOf($actor, $method, $path, $private));
  }

  #[Test]
  #[DataProvider('guestWrites')]
  public function aGuestWritesOnNeitherAPublicNorAPrivateImage(string $path): void {
    $this->bootActors();

    self::assertSame(401, $this->statusOf('guest', 'POST', $path, $this->uploadImage($this->ownerToken, true)));
    self::assertSame(401, $this->statusOf('guest', 'POST', $path, $this->uploadImage($this->ownerToken, false)));
  }

  #[Test]
  #[DataProvider('publicChecks')]
  public function anImageThePortCallsPublicIsOpen(string $actor, string $method, string $path, int $open, int $refused): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, false);
    $this->portAnswers(true);

    self::assertSame($open, $this->statusOf($actor, $method, $path, $image));
  }

  #[Test]
  #[DataProvider('publicChecks')]
  public function anImageThePortCallsPrivateIsRefused(string $actor, string $method, string $path, int $open, int $refused): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);
    $this->portAnswers(false);

    self::assertSame($refused, $this->statusOf($actor, $method, $path, $image));
  }

  #[Test]
  #[DataProvider('publicChecks')]
  public function aPublicImageOfADeletedOwnerIsRefused(string $actor, string $method, string $path, int $open, int $refused): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);
    $this->softDelete($this->bootAdministrator(), $this->ownerId);

    self::assertSame($refused, $this->statusOf($actor, $method, $path, $image));
  }

  #[Test]
  #[DataProvider('publicChecks')]
  public function aPublicImageWithoutAnOwnerIsOpen(string $actor, string $method, string $path, int $open, int $refused): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);
    $this->removeOwner($image);

    self::assertSame($open, $this->statusOf($actor, $method, $path, $image));
  }

  #[Test]
  #[TestWith(['guest'])]
  #[TestWith(['nonOwner'])]
  public function aPublishedCollectionOfADeletedOwnerIsRefused(string $actor): void {
    $this->bootActors();
    $collection = $this->collectionWith($this->uploadImage($this->ownerToken, false));
    $this->addToExplore($this->ownerToken, $collection);
    $paths = ['/api/collections/%s', '/api/collections/%s/cover', '/api/collections/%s/download', '/api/feeds/%s/items'];
    self::assertSame([200, 200, 200, 200], \array_map(fn (string $path): int => $this->statusOf($actor, 'GET', $path, $collection), $paths));

    $this->softDelete($this->bootAdministrator(), $this->ownerId);

    self::assertSame([404, 404, 404, 404], \array_map(fn (string $path): int => $this->statusOf($actor, 'GET', $path, $collection), $paths));
  }

  #[Test]
  public function aSharedCollectionOfADeletedOwnerStaysOpenByItsLink(): void {
    $this->bootActors();
    $collection = $this->sharedCollectionWith($this->uploadImage($this->ownerToken, false));
    $this->addToExplore($this->ownerToken, $collection);
    $this->softDelete($this->bootAdministrator(), $this->ownerId);

    self::assertSame(200, $this->statusOf('guest', 'GET', '/api/collections/%s', $collection));
  }

  #[Test]
  public function anAdministratorStillTakesDownWhatADeletedOwnerPublished(): void {
    $this->bootActors();
    $withdrawn = $this->uploadImage($this->ownerToken, true);
    $deleted = $this->uploadImage($this->ownerToken, true);
    $adminToken = $this->bootAdministrator();
    $this->softDelete($adminToken, $this->ownerId);
    self::assertSame(2, $this->countRowsByColumn('item', 'added_by', $this->ownerId));

    self::assertSame(204, $this->sendJson('PATCH', '/api/admin/media/' . $withdrawn, $adminToken, ['description' => 'moderated']));
    $this->removeFromExplore($adminToken, $withdrawn);
    self::assertSame(1, $this->countRowsByColumn('item', 'added_by', $this->ownerId));
    self::assertSame(204, $this->sendJson('DELETE', '/api/admin/media/' . $deleted, $adminToken));

    self::assertSame(0, $this->countRowsByColumn('item', 'added_by', $this->ownerId));
    self::assertSame([1, 0], [$this->countRowsByColumn('media', 'uuid', $withdrawn), $this->countRowsByColumn('media', 'uuid', $deleted)]);
  }

  #[Test]
  public function theExploreVoterGrantsWhatThePortCallsPublic(): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, false));
    $this->portAnswers(true);

    self::assertSame([ResourceAccess::View, ResourceAccess::Detail], $this->grantedBy(ExploreVoter::class, 'guest', $resource));
  }

  #[Test]
  public function theExploreVoterRefusesWhatThePortCallsPrivate(): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, true));
    $this->portAnswers(false);

    self::assertSame([], $this->grantedBy(ExploreVoter::class, 'nonOwner', $resource));
  }

  #[Test]
  #[TestWith(['guest'])]
  #[TestWith(['nonOwner'])]
  public function theListTheExploreVoterAndThePortAgree(string $actor): void {
    $this->bootActors();
    $public = [$this->uploadImage($this->ownerToken, true), $this->uploadImage($this->nonOwnerToken, true)];
    $private = [$this->uploadImage($this->ownerToken, false), $this->uploadImage($this->nonOwnerToken, false)];
    $this->sharedCollectionWith($private[0]);
    $images = [...$public, ...$private];

    self::assertEqualsCanonicalizing($public, $this->listed($actor));
    self::assertSame($public, \array_values(\array_filter(
      $images,
      fn (string $image): bool => $this->grantedBy(ExploreVoter::class, $actor, $this->imageResource($image)) === [ResourceAccess::View, ResourceAccess::Detail],
    )));
    /** @var VisibilityInterface $visibility */
    $visibility = static::getContainer()->get(VisibilityInterface::class);
    self::assertSame($public, \array_values(\array_filter(
      $images,
      static fn (string $image): bool => $visibility->isPublic(ID::fromString($image)),
    )));
  }

  #[Test]
  #[Group('sc-1716')]
  public function theListKeepsItsPublicFilterWhileOnlyPublicImagesAreAllowed(): void {
    $this->bootActors();
    $public = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    self::assertSame([$public], $this->listed('guest'));

    $this->allowOnlyPublicImages();

    self::assertSame([$public], $this->listed('guest'));
    self::assertSame([$public], $this->listed('nonOwner'));
    self::assertSame(404, $this->statusOf('guest', 'GET', '/api/media/%s', $private));
  }

  #[Test]
  public function thePortAnswersTheSameWhileOnlyPublicImagesAreAllowed(): void {
    $this->bootActors();
    $public = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    $this->allowOnlyPublicImages();
    /** @var VisibilityInterface $visibility */
    $visibility = static::getContainer()->get(VisibilityInterface::class);

    self::assertTrue($visibility->isPublic(ID::fromString($public)));
    self::assertFalse($visibility->isPublic(ID::fromString($private)));
  }

  #[Test]
  public function theOwnerReadsTheBookmarkStatusOfAnImageThePortCallsPrivate(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);
    $this->portAnswers(false);

    self::assertSame(200, $this->statusOf('owner', 'GET', '/api/media/%s/bookmark/status', $image));
  }

  #[Test]
  public function aViewerOfASharedCollectionGetsNoBookmarkStatusForAPrivateImageInIt(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, false);
    $this->sharedCollectionWith($image);

    self::assertSame(200, $this->statusOf('nonOwner', 'GET', '/api/media/%s/comments', $image));
    self::assertSame(404, $this->statusOf('nonOwner', 'GET', '/api/media/%s/bookmark/status', $image));
    self::assertSame(200, $this->statusOf('owner', 'GET', '/api/media/%s/bookmark/status', $image));
  }

  private function portAnswers(bool $isPublic): void {
    $implementation = static::getContainer()->get(VisibilityInterface::class);
    $this->useEnv([]);

    static::getContainer()->set($implementation::class, $this->visibilityAnswering($isPublic));
  }

  private function allowOnlyPublicImages(): void {
    $this->saveSettings('media', [
      'maxSize' => '15M',
      'allowedFormats' => 'png',
      'allowOnlyPublicMedia' => true,
      'enableDeduplication' => false,
    ]);
    $this->saveSettings('image', [
      'stripExifMetadata' => true,
      'compressionQuality' => 80,
    ]);
  }

  private function statusOf(string $actor, string $method, string $path, string $image): int {
    $body = null;

    if (\str_ends_with($path, 'comments') && $method === 'POST') {
      $body = ['content' => 'a comment'];
    }

    return $this->sendJson($method, \sprintf($path, $image), $this->token($actor), $body);
  }

  private function token(string $actor): ?string {
    return match ($actor) {
      'owner' => $this->ownerToken,
      'nonOwner' => $this->nonOwnerToken,
      default => null,
    };
  }

  /**
   * @return list<string>
   */
  private function listed(string $actor): array {
    self::assertSame(200, $this->sendJson('GET', '/api/feeds/explore/items?limit=50', $this->token($actor)));
    /** @var list<array{resource: array{id: string}}> $rows */
    $rows = $this->responsePayload()['data'];

    return \array_column(\array_column($rows, 'resource'), 'id');
  }
}
