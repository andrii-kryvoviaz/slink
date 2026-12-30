<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesImageWrites;

#[Group('sc-1179')]
#[Group('sc-1215')]
#[Group('sc-1220')]
#[Group('sc-1227')]
#[Group('sc-1225')]
final class MediaStoreUpgradeTest extends HttpTestCase {
  use DrivesExplore;
  use DrivesImageWrites;
  use RollsBackToPreviousRelease;

  private const string DESCRIPTION = 'Tom & Jerry <b>"quoted"</b>';
  private const string STORED_DESCRIPTION = 'Tom & Jerry <b>"quoted"</b>';

  private string $imageId = '';
  private string $signedPath = '';
  private string $readerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->imageId = $this->uploadTaggedLicensedImage(self::DESCRIPTION);
    $this->signedPath = $this->publishSignedResizeShare($this->uploadDescribedImage('shared by signed link'));
    $this->createUser('signed-reader@local.test', 'signedreader', self::PASSWORD);
    $this->readerToken = $this->login('signedreader', self::PASSWORD);

    $this->rollBackToPreviousRelease();
    $this->bootApplicationOnPreviousReleaseDatabase();
  }

  #[Test]
  public function anImageFromThePreviousReleaseReloadsFromItsRows(): void {
    $this->forgetLoadedRows();

    $image = $this->mediaStore()->get(ID::fromString($this->imageId));

    self::assertInstanceOf(Media::class, $image);
    self::assertSame($this->ownerId, $image->getUserId()?->toString());
    self::assertSame(self::STORED_DESCRIPTION, $image->getAttributes()->getDescription());
    self::assertSame([$this->attachedTagId], $image->getTagIds());
    self::assertSame(License::CC_BY, $image->getLicense());
    self::assertEquals(new Image(new Dimensions(2, 2)), $image->getMetadata()->getKind());
  }

  #[Test]
  #[DataProvider('imageWrites')]
  public function aWriteOnAnImageFromThePreviousReleaseSucceeds(string $write): void {
    self::assertWriteSucceeded($this->performWrite($write, $this->imageId));
  }

  #[Test]
  public function aViewOfAnImageFromThePreviousReleaseCountsAndKeepsTheDescriptionAsTyped(): void {
    self::assertSame(200, $this->viewImage($this->imageId));

    self::assertSame(1, (int) $this->resourceColumn($this->imageId, 'views'));
    self::assertSame(self::STORED_DESCRIPTION, $this->imageColumn($this->imageId, 'description'));
  }

  #[Test]
  #[Group('sc-1203')]
  public function aViewOfAnImageFromThePreviousReleaseAddsToItsStoredCountAndAWriteKeepsIt(): void {
    $this->doctrine()->getConnection()->executeStatement('UPDATE resource SET views = 41 WHERE uuid = ?', [$this->imageId]);

    self::assertSame(200, $this->viewImage($this->imageId));
    self::assertWriteSucceeded($this->updateImage($this->imageId, ['description' => null]));

    self::assertSame(42, (int) $this->resourceColumn($this->imageId, 'views'));
  }

  #[Test]
  public function anUpdateOfAnImageFromThePreviousReleaseKeepsTheDescriptionAsTyped(): void {
    $this->removeFromExplore($this->ownerToken, $this->imageId);
    self::assertWriteSucceeded($this->updateImage($this->imageId, ['description' => null]));

    self::assertSame(self::STORED_DESCRIPTION, $this->imageColumn($this->imageId, 'description'));
    self::assertNotContains($this->imageId, $this->explored());
  }

  #[Test]
  public function batchDeleteRemovesAnImageFromThePreviousRelease(): void {
    self::assertSame(200, $this->send('POST', '/api/media/batch/delete', $this->ownerToken, [
      'ids' => [$this->imageId],
    ]));

    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $this->imageId));
  }

  #[Test]
  public function unpublishingAnImageFromThePreviousReleaseRemovesItFromExplore(): void {
    $this->removeFromExplore($this->ownerToken, $this->imageId);

    self::assertNotContains($this->imageId, $this->explored());
  }

  #[Test]
  public function aBatchRetagsAnImageFromThePreviousRelease(): void {
    self::assertSame(200, $this->send('POST', '/api/media/batch/tags', $this->ownerToken, [
      'ids' => [$this->imageId],
      'remove' => [$this->attachedTagId],
      'add' => [$this->freeTagId],
    ]));

    self::assertSame(
      [$this->freeTagId],
      $this->doctrine()->getConnection()->fetchFirstColumn(
        'SELECT tag_id FROM resource_tag WHERE resource_id = ?',
        [$this->imageId],
      ),
    );
  }

  #[Test]
  public function aDefaultLicenseSyncReachesAnImageFromThePreviousRelease(): void {
    self::assertWriteSucceeded($this->send('PATCH', '/api/user/preferences', $this->ownerToken, [
      'license.default' => 'cc0',
      'license.syncToMedia' => true,
    ]));

    self::assertSame(
      'cc0',
      $this->doctrine()->getConnection()->fetchOne('SELECT license FROM media WHERE uuid = ?', [$this->imageId]),
    );
  }

  #[Test]
  public function aMissingHashIsCalculatedForAnImageFromThePreviousRelease(): void {
    $this->doctrine()->getConnection()->executeStatement('UPDATE media SET sha1_hash = NULL WHERE uuid = ?', [$this->imageId]);
    $this->forgetLoadedRows();

    [$status, $output] = $this->consoleResult(['command' => 'media:calculate-missing-hashes']);

    self::assertSame(0, $status, $output);

    self::assertSame(40, \strlen((string) $this->imageColumn($this->imageId, 'sha1_hash')));
  }

  #[Test]
  public function purgingAUserRemovesAnImageFromThePreviousRelease(): void {
    $this->softDelete($this->adminToken, $this->ownerId);
    self::assertSame(204, $this->send('DELETE', '/api/user/' . $this->ownerId, $this->adminToken));

    self::assertSame(0, $this->countRowsByColumn('resource', 'user_id', $this->ownerId));
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $this->imageId));
  }

  #[Test]
  public function imagesKeepWorkingBesideTheOtherStoresAfterBoot(): void {
    $imageId = $this->uploadTaggedLicensedImage('side by side');

    self::assertWriteSucceeded($this->performWrite('addToCollection', $imageId));
    self::assertNotSame('', $this->createImageShare($this->ownerToken, $imageId));
    self::assertNotSame('', $this->postComment($this->adminToken, $imageId, 'nice'));
    self::assertWriteSucceeded($this->send('POST', \sprintf('/api/media/%s/bookmark', $imageId), $this->adminToken));
    self::assertSame(200, $this->send('GET', '/api/feeds/explore/items', $this->ownerToken));
    self::assertStringContainsString($imageId, (string) $this->client->getResponse()->getContent());

    self::assertSame(2, $this->countRowsByColumn('item', 'resource_id', $imageId));
    self::assertSame(1, $this->countRowsByColumn('bookmark', 'resource_id', $imageId));
  }

  #[Test]
  public function aSignedShareLinkIssuedBeforeTheUpgradeStillOpens(): void {
    self::assertSame(200, $this->send('GET', $this->signedPath, $this->readerToken));
    self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
    $served = \getimagesizefromstring((string) $this->client->getInternalResponse()->getContent());
    self::assertIsArray($served);
    self::assertSame(1, $served[0]);
  }

  private function publishSignedResizeShare(string $imageId): string {
    /** @var UrlSignatureInterface $signature */
    $signature = static::getContainer()->get(UrlSignatureInterface::class);

    self::assertContains($this->send('POST', \sprintf('/api/media/%s/shares?width=1', $imageId), $this->ownerToken), [200, 201]);
    $this->publishShare($this->ownerToken, $this->extractId((string) $this->client->getResponse()->getContent()));

    return \sprintf('/api/image/%s.png?width=1&s=%s', $imageId, $signature->sign($imageId, ['width' => 1]));
  }

  private function mediaStore(): MediaStoreRepositoryInterface {
    /** @var MediaStoreRepositoryInterface $store */
    $store = static::getContainer()->get(MediaStoreRepositoryInterface::class);

    return $store;
  }
}
