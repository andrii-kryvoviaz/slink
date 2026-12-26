<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\Enum\MediaFormat;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Repository\SettingsRepositoryInterface;
use Symfony\Component\Clock\ClockInterface;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1716')]
final class ExploreUpgradeTest extends HttpTestCase {
  use DrivesExplore;
  use RollsBackToPreviousRelease;

  private ClockInterface $clock;
  private string $ownerToken = '';
  private string $published = '';
  private string $private = '';

  /** @var list<string> */
  private array $public = [];

  protected function setUp(): void {
    parent::setUp();

    $this->clock = self::mockTime();
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'allowGuestUploads' => true]);
    $this->createUser('explore-owner@local.test', 'exploreowner', self::PASSWORD);
    $this->createUser('explore-non-owner@local.test', 'explorenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('exploreowner', self::PASSWORD);
    $nonOwnerToken = $this->login('explorenonowner', self::PASSWORD);

    $this->published = $this->uploadImage($this->ownerToken, true);
    $this->clock->sleep(1);
    $guest = $this->guestImage();
    $theirs = $this->uploadImage($nonOwnerToken, true);
    $this->clock->sleep(0.25);
    $this->private = $this->uploadImage($this->ownerToken, false);
    $latest = $this->uploadImage($this->ownerToken, true);
    $this->public = [$this->published, $guest, $theirs, $latest];
  }

  #[Test]
  public function aGuestSeesTheSameImagesInTheSameOrderAfterTheUpgrade(): void {
    $this->explore()->executeStatement("UPDATE item SET uuid = resource_id WHERE root_id = (SELECT uuid FROM feed WHERE type = 'explore')");
    $before = $this->pages();
    self::assertEqualsCanonicalizing($this->public, $this->exploreList());

    $this->upgrade();

    self::assertSame($before, $this->pages());
    self::assertEqualsCanonicalizing($this->public, $this->explored());
  }

  #[Test]
  public function anUpgradeWithOnlyPublicImagesAllowedListsNoPrivateImage(): void {
    $this->storeLegacyOnlyPublicSetting();

    $this->upgrade();

    $items = $this->exploreItems();
    self::assertEqualsCanonicalizing($this->public, \array_column($items, 'resource_id'));
    self::assertEqualsCanonicalizing($this->public, $this->exploreList());
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s', $this->private)));
    self::assertFalse($this->reportedPublic($this->private, $this->ownerToken));

    $this->allowOnlyPublicImages(false);

    self::assertSame($items, $this->exploreItems());
    self::assertEqualsCanonicalizing($this->public, $this->exploreList());
  }

  #[Test]
  public function theVisibilityToggleWorksOnImagesFromBeforeTheUpgrade(): void {
    $this->upgrade();

    $this->removeFromExplore($this->ownerToken, $this->published);
    $this->addToExplore($this->ownerToken, $this->private);

    $expected = [...\array_slice($this->public, 1), $this->private];
    self::assertEqualsCanonicalizing($expected, $this->explored());
    self::assertEqualsCanonicalizing($expected, $this->exploreList());
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s', $this->published)));
    self::assertSame(200, $this->sendJson('GET', \sprintf('/api/media/%s', $this->private)));
  }

  private function storeLegacyOnlyPublicSetting(): void {
    $settings = static::getContainer()->get(SettingsRepositoryInterface::class);
    self::assertInstanceOf(SettingsRepositoryInterface::class, $settings);
    $settings->setBulk([
      'image.maxSize' => '15M',
      'image.allowedFormats' => MediaFormat::Png->bit(),
      'image.stripExifMetadata' => true,
      'image.compressionQuality' => 80,
      'image.allowOnlyPublicImages' => true,
      'image.enableDeduplication' => false,
    ], SettingCategory::Image);

    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->flush();
  }

  private function upgrade(): void {
    $this->rollBackToPreviousRelease();
    $this->bootApplicationOnPreviousReleaseDatabase();
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function pages(): array {
    $pages = [];

    foreach (['/api/feeds/explore/items?limit=50', '/api/feeds/explore/items?limit=2'] as $path) {
      $this->explore();
      self::assertSame(200, $this->sendJson('GET', $path));
      $pages[] = $this->responsePayload();
    }

    return $pages;
  }

  private function guestImage(): string {
    $this->client->request('POST', '/api/media', ['isPublic' => 'true'], ['image' => $this->sampleImage()]);
    self::assertContains($this->client->getResponse()->getStatusCode(), [200, 201]);

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }
}
