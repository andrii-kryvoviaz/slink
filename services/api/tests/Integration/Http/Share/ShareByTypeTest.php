<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1218')]
final class ShareByTypeTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('share-type-owner@local.test', 'sharetypeowner', self::PASSWORD);
    $this->createUser('share-type-non-owner@local.test', 'sharetypenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('sharetypeowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('sharetypenonowner', self::PASSWORD);
  }

  #[Test]
  #[TestWith(['image', 0])]
  #[TestWith(['collection', 1])]
  public function aNewShareIsPublishedAccordingToItsType(string $type, int $published): void {
    [$share] = $this->share($type);

    self::assertSame($published, (int) $this->column($share, 'is_published'));
  }

  #[Test]
  #[TestWith(['image', false, false, true])]
  #[TestWith(['image', true, false, false])]
  #[TestWith(['image', false, true, true])]
  #[TestWith(['collection', false, false, true])]
  #[TestWith(['collection', false, true, false])]
  #[TestWith(['collection', true, false, true])]
  public function unlockingFollowsTheGuestGateOfTheShareType(string $type, bool $mediaGate, bool $collectionGate, bool $guestMayUnlock): void {
    [$share] = $this->share($type);
    $this->publishShare($this->ownerToken, $share);
    $this->setSharePassword($this->ownerToken, $share, self::SHARE_PASSWORD);
    $this->setAccessSettings([
      'requireAuthForMediaShares' => $mediaGate,
      'requireAuthForCollectionShares' => $collectionGate,
    ]);

    $expected = 404;

    if ($guestMayUnlock) {
      $expected = 204;
    }

    self::assertSame($expected, $this->unlockShare($share, self::SHARE_PASSWORD)[0]);
    self::assertSame(204, $this->unlockAs($this->nonOwnerToken, $share));
    self::assertSame(204, $this->unlockAs($this->ownerToken, $share));
  }

  #[Test]
  public function deletingAnImageRemovesAllItsSharesAndShortUrls(): void {
    $image = $this->uploadImage($this->ownerToken, false);
    $original = $this->createImageShare($this->ownerToken, $image);
    self::assertSame(201, $this->apiRequest('POST', \sprintf('/api/media/%s/shares?width=1', $image), $this->ownerToken));
    $variant = $this->extractId((string) $this->client->getResponse()->getContent());
    [$other] = $this->share('image');

    self::assertSame(204, $this->apiRequest('DELETE', \sprintf('/api/media/%s', $image), $this->ownerToken));

    foreach ([$original, $variant] as $share) {
      self::assertSame(0, $this->countRowsByColumn('share', 'uuid', $share));
      self::assertSame(0, $this->countRowsByColumn('short_url', 'share_id', $share));
    }

    self::assertSame(1, $this->countRowsByColumn('share', 'uuid', $other));
    self::assertSame(1, $this->countRowsByColumn('short_url', 'share_id', $other));
  }

  #[Test]
  public function deletingACollectionRemovesItsShareAndShortUrl(): void {
    [$share, $collection] = $this->share('collection');

    self::assertSame(204, $this->sendJson('DELETE', \sprintf('/api/collections/%s', $collection), $this->ownerToken));

    self::assertSame(0, $this->countRowsByColumn('share', 'uuid', $share));
    self::assertSame(0, $this->countRowsByColumn('short_url', 'share_id', $share));
  }

  /**
   * @return array{0: string, 1: string}
   */
  private function share(string $type): array {
    if ($type === 'image') {
      $image = $this->uploadImage($this->ownerToken, false);

      return [$this->createImageShare($this->ownerToken, $image), $image];
    }

    $collection = $this->createCollection($this->ownerToken);

    return [$this->createCollectionShare($this->ownerToken, $collection), $collection];
  }

  private function unlockAs(string $token, string $shareId): int {
    return $this->sendJson('POST', \sprintf('/api/share/%s/unlock', $shareId), $token, ['password' => self::SHARE_PASSWORD]);
  }

  private function column(string $shareId, string $column): mixed {
    self::assertSame(1, $this->countRowsByColumn('share', 'uuid', $shareId));

    /** @var \Doctrine\ORM\EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);

    return $entityManager->getConnection()->fetchOne(\sprintf('SELECT %s FROM share WHERE uuid = ?', $column), [$shareId]);
  }
}
