<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Bookmark;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031202314;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Migration\Baseline;
use Tests\Integration\Migration\SeedsRows;

#[Group('sc-1215')]
final class BookmarkCountColumnUpgradeTest extends HttpTestCase {
  use RollsBackToPreviousRelease;
  use SeedsRows;

  private const int DRIFTED_COUNT = 9;
  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string FIRST_READER = '10000000-0000-4000-8000-000000000002';
  private const string SECOND_READER = '10000000-0000-4000-8000-000000000003';
  private const string POPULAR = '20000000-0000-4000-8000-000000000001';
  private const string LONELY = '20000000-0000-4000-8000-000000000002';
  private const string FIRST_BOOKMARK = '30000000-0000-4000-8000-000000000001';
  private const string SECOND_BOOKMARK = '30000000-0000-4000-8000-000000000002';

  private string $ownerToken = '';
  private string $firstReaderToken = '';
  private string $popularImageId = '';
  private string $lonelyImageId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('upgrade-count-owner@local.test', 'upgradecountowner', self::PASSWORD);
    $this->createUser('upgrade-count-first@local.test', 'upgradecountfirst', self::PASSWORD);
    $this->createUser('upgrade-count-second@local.test', 'upgradecountsecond', self::PASSWORD);
    $this->ownerToken = $this->login('upgradecountowner', self::PASSWORD);
    $this->firstReaderToken = $this->login('upgradecountfirst', self::PASSWORD);
    $secondReaderToken = $this->login('upgradecountsecond', self::PASSWORD);
    $this->popularImageId = $this->uploadImage($this->ownerToken, true);
    $this->lonelyImageId = $this->uploadImage($this->ownerToken, true);
    $this->bookmark($this->firstReaderToken, $this->popularImageId);
    $this->bookmark($secondReaderToken, $this->popularImageId);

    $this->rollBackToPreviousRelease();
    $this->connection()->executeStatement('UPDATE "image" SET bookmark_count = ?', [self::DRIFTED_COUNT]);
    $this->bootApplicationOnPreviousReleaseDatabase();
  }

  private function bookmark(string $token, string $imageId): void {
    self::assertSame(201, $this->apiRequest('POST', \sprintf('/api/media/%s/bookmark', $imageId), $token));
  }

  private function forgetLoadedRows(): void {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->clear();
  }

  /**
   * @return list<string>
   */
  private function imageColumns(): array {
    /** @var list<string> $columns */
    $columns = $this->connection()->fetchFirstColumn("SELECT name FROM pragma_table_info('media')");

    return $columns;
  }

  /**
   * @return array<string, mixed>
   */
  private function listedCounts(): array {
    $this->forgetLoadedRows();
    self::assertSame(200, $this->apiRequest('GET', '/api/feeds/explore/items', $this->firstReaderToken));

    /** @var array{data: list<array{id: string, bookmarkCount: int}>} $payload */
    $payload = $this->responsePayload();

    return \array_column(\array_column($payload['data'], 'resource'), 'bookmarkCount', 'id');
  }

  #[Test]
  public function theUpgradeDropsTheStoredCountColumnAndKeepsTheOtherColumns(): void {
    $columns = $this->imageColumns();

    self::assertNotContains('bookmark_count', $columns);
    self::assertContains('alt', $columns);
    self::assertContains('version', $columns);
    self::assertContains('views', $this->connection()->fetchFirstColumn("SELECT name FROM pragma_table_info('resource')"));
  }

  #[Test]
  public function afterTheUpgradeEveryCountIsDerivedFromTheBookmarkRowsNotTheDroppedColumn(): void {
    self::assertEquals([$this->popularImageId => 2, $this->lonelyImageId => 0], $this->listedCounts());
  }

  #[Test]
  public function afterTheUpgradeBookmarksStillAddAndRemoveAndTheCountFollows(): void {
    $this->bookmark($this->firstReaderToken, $this->lonelyImageId);

    self::assertEquals([$this->popularImageId => 2, $this->lonelyImageId => 1], $this->listedCounts());

    self::assertContains(
      $this->apiRequest('DELETE', \sprintf('/api/media/%s/bookmark', $this->popularImageId), $this->firstReaderToken),
      [200, 204],
    );

    self::assertEquals([$this->popularImageId => 1, $this->lonelyImageId => 1], $this->listedCounts());
  }

  #[Test]
  public function theMigrationReverts(): void {
    $connection = $this->start(Baseline::version(Version20261031202314::class));
    $this->seedUser($connection, self::OWNER, 'revertowner');
    $this->seedUser($connection, self::FIRST_READER, 'revertfirst');
    $this->seedUser($connection, self::SECOND_READER, 'revertsecond');
    $this->seedImage($connection, self::POPULAR, self::OWNER);
    $this->seedImage($connection, self::LONELY, self::OWNER);
    $this->seedBookmark($connection, self::FIRST_BOOKMARK, self::FIRST_READER, self::POPULAR);
    $this->seedBookmark($connection, self::SECOND_BOOKMARK, self::SECOND_READER, self::POPULAR);

    self::ensureKernelShutdown();
    static::bootKernel(['environment' => 'test']);

    [$status, $output] = $this->consoleResult([
      'command' => 'doctrine:migrations:execute',
      'versions' => [Version20261031202314::class],
      '--down' => true,
    ]);

    self::assertSame(0, $status, $output);
    self::assertContains('bookmark_count', $this->connection()->fetchFirstColumn("SELECT name FROM pragma_table_info('image')"));
    self::assertEquals(
      [self::POPULAR => 2, self::LONELY => 0],
      $this->connection()->fetchAllKeyValue('SELECT uuid, bookmark_count FROM "image"'),
    );
  }
}
