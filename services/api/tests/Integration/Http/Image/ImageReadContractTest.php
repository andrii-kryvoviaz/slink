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

  private const array ROW_KEYS = ['id', 'owner', 'url', 'attributes', 'metadata', 'collections', 'tags'];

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

    $payload = $this->read('/api/images/history?limit=10', $this->ownerToken);

    self::assertSame(['size' => 10, 'total' => 2], $payload['meta']);
    self::assertIsArray($payload['data']);
    self::assertEqualsCanonicalizing([$private, $public], \array_column($payload['data'], 'id'));

    foreach ($payload['data'] as $row) {
      self::assertIsArray($row);
      self::assertSame(self::ROW_KEYS, \array_keys($row));
      self::assertSame(['id' => $this->ownerId, 'displayName' => 'contractowner'], $row['owner']);
      self::assertIsString($row['id']);
      self::assertSame(\sprintf('/api/image/public/%s.png', $row['id']), $row['url']);
      self::assertIsArray($row['attributes']);
      self::assertSame(
        ['fileName', 'caption', 'alt', 'isPublic', 'createdAt', 'views'],
        \array_keys($row['attributes']),
      );
      self::assertIsArray($row['metadata']);
      self::assertSame(['size', 'mimeType', 'width', 'height'], \array_keys($row['metadata']));
    }

    self::assertSame([$theirs], \array_column($this->rows('/api/images/history?limit=10', $this->nonOwnerToken), 'id'));
  }

  #[Test]
  public function historyExistsAnswersForTheCallersImagesOnly(): void {
    $this->bootActors();
    $this->uploadImage($this->ownerToken, true);

    self::assertSame(['exists' => true], $this->read('/api/images/history/exists', $this->ownerToken));
    self::assertSame(['exists' => false], $this->read('/api/images/history/exists', $this->nonOwnerToken));
  }

  #[Test]
  #[TestWith(['/api/images/history'])]
  #[TestWith(['/api/images/history/exists'])]
  #[TestWith(['/api/images/by-id?uuid[]=' . self::UNKNOWN_ID])]
  #[TestWith(['/api/image/' . self::UNKNOWN_ID . '/detail'])]
  public function guestIsRefused(string $path): void {
    self::assertSame(401, $this->sendJson('GET', $path));
  }

  #[Test]
  public function byIdReturnsOwnImagesAndOmitsThoseOfOthers(): void {
    $this->bootActors();
    $private = $this->uploadImage($this->ownerToken, false);
    $public = $this->uploadImage($this->ownerToken, true);
    $path = \sprintf('/api/images/by-id?uuid[]=%s&uuid[]=%s', $private, $public);

    $rows = $this->rows($path, $this->ownerToken);

    self::assertEqualsCanonicalizing([$private, $public], \array_column($rows, 'id'));

    foreach ($rows as $row) {
      self::assertSame(['id', 'attributes', 'metadata', 'owner', 'bookmarkCount'], \array_keys($row));
      self::assertSame(['id' => $this->ownerId, 'displayName' => 'contractowner'], $row['owner']);
      self::assertSame(0, $row['bookmarkCount']);
    }

    self::assertSame([], $this->rows($path, $this->nonOwnerToken));
  }

  #[Test]
  public function existsIsOpenToGuestsAndSeesOnlyPublicImages(): void {
    $this->bootActors();
    $this->uploadImage($this->ownerToken, false);

    self::assertSame(['exists' => false], $this->read('/api/images/exists'));

    $this->uploadImage($this->ownerToken, true);

    self::assertSame(['exists' => true], $this->read('/api/images/exists'));
    self::assertSame(['exists' => true], $this->read('/api/images/exists', $this->nonOwnerToken));
  }

  #[Test]
  public function existsRefusesGuestsWhenUnauthenticatedAccessIsOff(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

    self::assertSame(401, $this->sendJson('GET', '/api/images/exists'));
  }

  #[Test]
  public function detailIsRefusedToNonOwner(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, false);
    $path = \sprintf('/api/image/%s/detail', $image);

    self::assertSame(403, $this->sendJson('GET', $path, $this->nonOwnerToken));

    $detail = $this->read($path, $this->ownerToken)['data'];

    self::assertIsArray($detail);
    self::assertSame($image, $detail['id']);
    self::assertSame([], $detail['user']);
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith([false])]
  public function onlyTheOwnerSharesAnImage(bool $isPublic): void {
    $this->bootActors();
    $path = \sprintf('/api/image/%s/share', $this->uploadImage($this->ownerToken, $isPublic));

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
