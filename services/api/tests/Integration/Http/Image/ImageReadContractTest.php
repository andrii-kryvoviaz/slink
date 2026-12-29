<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
#[Group('sc-1227')]
final class ImageReadContractTest extends HttpTestCase {
  use DrivesContracts;

  private const array ROW_KEYS = ['id', 'type', 'owner', 'isPublic', 'views', 'createdAt', 'updatedAt', 'bookmarkCount', 'description', 'media', 'isBookmarked', 'collections', 'tags'];

  private const array MEDIA_KEYS = ['url', 'fileName', 'alt', 'mimeType', 'width', 'height', 'size', 'license'];

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->ownerId = $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  #[Test]
  public function historyListsOnlyTheCallersImages(): void {
    $this->bootActors();
    $private = $this->uploadImage($this->ownerToken, false);
    $public = $this->uploadImage($this->ownerToken, true);
    $theirs = $this->uploadImage($this->nonOwnerToken, true);

    $payload = $this->read('/api/media?limit=10&includeTags=true', $this->ownerToken);

    self::assertSame(['size' => 10, 'total' => 2], $payload['meta']);
    self::assertIsArray($payload['data']);
    self::assertEqualsCanonicalizing([$private, $public], \array_column($payload['data'], 'id'));

    foreach ($payload['data'] as $row) {
      self::assertIsArray($row);
      self::assertSame(self::ROW_KEYS, \array_keys($row));
      self::assertSame(['id' => $this->ownerId, 'displayName' => 'contractowner'], $row['owner']);
      self::assertIsString($row['id']);
      if ($row['isPublic']) {
        self::assertSame(\sprintf('/api/media/public/%s.png', $row['id']), $row['media']['url']);
      } else {
        self::assertSame(\sprintf('/api/media/%s.png', $row['id']), $row['media']['url']);
      }
      self::assertSame(self::MEDIA_KEYS, \array_keys($row['media']));
    }

    self::assertSame([$theirs], \array_column($this->rows('/api/media?limit=10', $this->nonOwnerToken), 'id'));
  }

  #[Test]
  #[TestWith(['/api/media'])]
  public function guestIsRefused(string $path): void {
    self::assertSame(401, $this->sendJson('GET', $path));
  }

  #[Test]
  public function detailIsRefusedToNonOwner(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, false);
    $path = \sprintf('/api/media/%s', $image);

    self::assertSame(404, $this->sendJson('GET', $path, $this->nonOwnerToken));

    $detail = $this->read($path, $this->ownerToken);

    self::assertSame($image, $detail['id']);
    self::assertFalse($detail['isPublic']);
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith([false])]
  public function onlyTheOwnerSharesAnImage(bool $isPublic): void {
    $this->bootActors();
    $path = \sprintf('/api/media/%s/shares', $this->uploadImage($this->ownerToken, $isPublic));

    self::assertSame(401, $this->sendJson('POST', $path));
    self::assertSame(404, $this->sendJson('POST', $path, $this->nonOwnerToken));
    self::assertSame(201, $this->sendJson('POST', $path, $this->ownerToken));
    self::assertSame(
      ['shareId', 'shareUrl', 'type', 'created', 'expiresAt', 'requiresPassword'],
      \array_keys($this->responsePayload()),
    );
  }

  #[Test]
  public function licensesAreEmptyWhenLicensingIsOff(): void {
    $this->useEnv(['MEDIA_ENABLE_LICENSING' => 'false']);

    self::assertSame(['licenses' => []], $this->read('/api/licenses'));
  }

  #[Test]
  public function licensesAreListedToGuestsEvenWhenUnauthenticatedAccessIsOff(): void {
    $previous = $_ENV['MEDIA_ENABLE_LICENSING'] ?? 'false';
    self::assertIsString($previous);

    try {
      $this->useEnv(['MEDIA_ENABLE_LICENSING' => 'true']);
      $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

      $licenses = $this->read('/api/licenses')['licenses'];

      self::assertIsArray($licenses);
      self::assertContains('cc0', \array_column($licenses, 'id'));

      foreach ($licenses as $license) {
        self::assertIsArray($license);
        self::assertSame(['id', 'title', 'name', 'description', 'url', 'isCreativeCommons'], \array_keys($license));
      }
    } finally {
      $this->useEnv(['MEDIA_ENABLE_LICENSING' => $previous]);
    }
  }
}
