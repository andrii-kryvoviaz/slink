<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1218')]
final class ShareResourceUpgradeTest extends HttpTestCase {
  use DrivesShareWrites;
  use RollsBackToPreviousRelease;

  private const string ORPHAN = 'b0000000-0000-4000-8000-000000000005';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $imageId = '';
  private string $originalShare = '';
  private string $collectionId = '';

  /** @var array<string, string> */
  private array $paths = [];

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('share-resource-owner@local.test', 'shareresourceowner', self::PASSWORD);
    $this->createUser('share-resource-non-owner@local.test', 'shareresourcenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('shareresourceowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('shareresourcenonowner', self::PASSWORD);

    $this->imageId = $this->uploadImage($this->ownerToken, false);
    $this->originalShare = $this->createImageShare($this->ownerToken, $this->imageId);
    $this->publishShare($this->ownerToken, $this->originalShare);
    $resized = $this->variantShare('?width=1');
    $this->publishShare($this->ownerToken, $resized);
    $unpublished = $this->variantShare('?width=2');

    $this->collectionId = $this->createCollection($this->ownerToken);
    $collectionShare = $this->createCollectionShare($this->ownerToken, $this->collectionId);
    $this->setSharePassword($this->ownerToken, $collectionShare, self::SHARE_PASSWORD);

    $this->paths = [
      'image short url' => '/i/' . $this->shortCodeOf($this->originalShare),
      'collection short url' => '/c/' . $this->shortCodeOf($collectionShare),
      'unpublished short url' => '/i/' . $this->shortCodeOf($unpublished),
      'signed variant' => '/api' . $this->targetPathOf($resized),
      'unpublished variant' => '/api' . $this->targetPathOf($unpublished),
      'protected collection' => '/api/collections/' . $this->collectionId,
    ];
  }

  #[Test]
  public function linksFromThePreviousReleaseRedirectAndAuthorizeAsBefore(): void {
    $before = $this->answers();

    $this->upgrade();

    self::assertSame($before, $this->answers());
    self::assertSame(
      [
        'image short url' => 302,
        'collection short url' => 302,
        'unpublished short url' => 404,
        'signed variant' => 200,
        'unpublished variant' => 404,
        'protected collection' => 423,
      ],
      \array_map(static fn (array $answer): int => $answer['status'], $before['guest']),
    );
  }

  #[Test]
  public function aShareOfAResourceThatNoLongerExistsIsRemovedWithItsShortUrl(): void {
    $this->rollBackToPreviousRelease();
    $this->connection()->insert('share', [
      'uuid' => self::ORPHAN,
      'target_url' => '/image/' . self::MISSING . '.png',
      'created_at' => '2025-01-01 00:00:00',
      'shareable_id' => self::MISSING,
      'shareable_type' => 'image',
      'is_published' => 1,
    ]);
    $this->connection()->insert('short_url', ['uuid' => self::ORPHAN, 'share_id' => self::ORPHAN, 'short_code' => 'orphaned']);

    $this->bootApplicationOnPreviousReleaseDatabase();

    self::assertSame(404, $this->apiRequest('GET', '/i/orphaned'));
    self::assertSame(0, $this->countRowsByColumn('share', 'uuid', self::ORPHAN));
    self::assertSame(0, $this->countRowsByColumn('short_url', 'share_id', self::ORPHAN));
    self::assertSame(302, $this->apiRequest('GET', $this->paths['image short url']));
  }

  #[Test]
  public function sharingAnImageAgainAfterTheUpgradeReturnsItsShare(): void {
    $this->upgrade();

    self::assertSame($this->originalShare, $this->shareImage($this->imageId, $this->ownerToken));
  }

  private function upgrade(): void {
    $this->rollBackToPreviousRelease();
    $this->bootApplicationOnPreviousReleaseDatabase();
  }

  /**
   * @return array<string, array<string, array{status: int, location: ?string}>>
   */
  private function answers(): array {
    $answers = [];

    foreach (['guest' => null, 'nonOwner' => $this->nonOwnerToken] as $actor => $token) {
      foreach ($this->paths as $name => $path) {
        $this->forgetLoadedRows();
        $status = $this->apiRequest('GET', $path, $token);
        $answers[$actor][$name] = ['status' => $status, 'location' => $this->client->getResponse()->headers->get('location')];
      }
    }

    return $answers;
  }

  private function variantShare(string $query): string {
    self::assertSame(201, $this->apiRequest('POST', \sprintf('/api/media/%s/shares%s', $this->imageId, $query), $this->ownerToken));

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function targetPathOf(string $shareId): string {
    $this->forgetLoadedRows();

    /** @var ShareRepositoryInterface $shares */
    $shares = static::getContainer()->get(ShareRepositoryInterface::class);
    $share = $shares->findById($shareId);
    self::assertNotNull($share);

    return $share->getTargetPath();
  }

  private function shortCodeOf(string $shareId): string {
    $code = $this->connection()->fetchOne('SELECT short_code FROM "short_url" WHERE share_id = ?', [$shareId]);
    self::assertIsString($code);

    return $code;
  }
}
