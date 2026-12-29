<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Integration\Http\ReelKernel;

#[Group('sc-2141')]
final class MediaSubtypeTest extends HttpTestCase {
  use DrivesFeedDelivery;
  use DrivesMedia;

  protected static ?string $class = null;

  #[\Override]
  protected static function getKernelClass(): string {
    return ReelKernel::class;
  }

  #[Test]
  #[TestWith(['media', 'owner'])]
  #[TestWith(['admin/media', 'admin'])]
  public function anotherKindOfMediaIsEdited(string $route, string $actor): void {
    $this->bootParties();
    $id = $this->reel();
    $token = $this->ownerToken;

    if ($actor === 'admin') {
      $token = $this->adminToken;
    }

    $this->succeed('PATCH', \sprintf('/api/%s/%s', $route, $id), $token, ['description' => 'a reel']);

    self::assertSame('a reel', $this->column($id, 'description'));
  }

  #[Test]
  public function theLicenseOfAnotherKindOfMediaIsSet(): void {
    $this->bootParties();
    $id = $this->reel();

    $this->succeed('PATCH', '/api/media/' . $id, $this->ownerToken, ['description' => null, 'license' => 'cc-by']);

    self::assertSame('cc-by', $this->column($id, 'license'));
  }

  #[Test]
  public function anotherKindOfMediaIsTagged(): void {
    $this->bootParties();
    $id = $this->reel();
    $added = $this->tag('added');

    $this->succeed('POST', \sprintf('/api/media/%s/tags/%s', $id, $added), $this->ownerToken);

    self::assertContains($added, $this->database()->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [$id]));
  }

  #[Test]
  public function theTagsOfAnotherKindOfMediaAreChangedInABatch(): void {
    $this->bootParties();
    $id = $this->reel();
    $added = $this->tag('added');

    $this->succeed('POST', '/api/media/batch/tags', $this->ownerToken, ['ids' => [$id], 'remove' => [$this->tagId], 'add' => [$added]]);

    self::assertSame(
      [$added],
      $this->database()->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [$id]),
    );
  }

  #[Test]
  #[TestWith(['owner'])]
  #[TestWith(['admin'])]
  #[TestWith(['batch'])]
  public function deletingAnotherKindOfMediaReachesEveryConsumer(string $way): void {
    $this->bootParties();
    $id = $this->reel();
    $file = $this->file($id);
    $this->assertEveryPartIsThere($id, $file);
    $this->database()->executeStatement('PRAGMA foreign_keys = OFF');

    $this->remove($way, $id);
    $this->consume('files');

    self::assertSame(self::consumed(self::nothing()), self::consumed($this->kept($id, $file)));
  }

  #[Test]
  public function purgingAUserDeletesMediaOfEveryKind(): void {
    $this->bootParties();
    $image = $this->furnished();
    $reel = $this->reel();
    $files = [$image => $this->file($image), $reel => $this->file($reel)];

    $this->succeed('DELETE', '/api/user/' . $this->ownerId, $this->adminToken);
    $this->consume('files');

    foreach ($files as $id => $file) {
      self::assertSame(self::nothing(), $this->kept($id, $file));
    }
  }

  #[Test]
  public function syncingTheDefaultLicenseUpdatesMediaOfEveryKind(): void {
    $this->bootParties();
    $image = $this->furnished();
    $reel = $this->reel();

    $this->succeed('PATCH', '/api/user/preferences', $this->ownerToken, [
      'license.default' => 'cc-by',
      'license.syncToMedia' => true,
    ]);

    self::assertSame('cc-by', $this->column($image, 'license'));
    self::assertSame('cc-by', $this->column($reel, 'license'));
  }

  #[Test]
  public function aCollectionIsDownloadedWithMediaOfEveryKind(): void {
    $this->bootParties();
    $image = $this->furnished();
    $reel = $this->reel();
    $names = [];

    $this->succeed('GET', \sprintf('/api/collections/%s/download', $this->collectionId), $this->ownerToken);
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_reel_zip_');
    \file_put_contents($path, $this->client->getInternalResponse()->getContent());
    $archive = new \ZipArchive();
    self::assertTrue($archive->open($path));

    for ($index = 0; $index < $archive->numFiles; $index++) {
      $names[] = \explode('-', (string) $archive->getNameIndex($index), 2)[1];
    }

    $archive->close();
    \unlink($path);

    self::assertSame([$this->file($image)->toString(), $this->file($reel)->toString()], $names);
  }

  #[Test]
  public function anotherKindOfMediaIsAnnouncedAndListedAsItselfAndNotAsAnImage(): void {
    $this->bootParties();
    $this->recordFeedPublications();
    $id = $this->reel();
    $this->database()->executeStatement('DELETE FROM message_queue');
    $this->publisher->messages = [];

    $this->succeed('PATCH', '/api/media/' . $id, $this->ownerToken, ['description' => 'a reel']);
    $this->consumeOne();

    self::assertCount(1, $this->publisher->messages);
    self::assertShapedAsAReel($id, $this->publisher->messages[0]['data']['resource']);

    $this->succeed('GET', '/api/feeds/explore/items', $this->ownerToken);
    /** @var array{data: list<array{resource: array<string, mixed>}>} $explored */
    $explored = $this->responsePayload();
    self::assertCount(1, $explored['data']);
    self::assertShapedAsAReel($id, $explored['data'][0]['resource']);

    $image = $this->uploadImage($this->ownerToken, false);
    $this->succeed('GET', '/api/media', $this->ownerToken);
    /** @var array{data: list<array<string, mixed>>} $listed */
    $listed = $this->responsePayload();
    self::assertSame([$image => 'image', $id => 'video'], \array_column($listed['data'], 'type', 'id'));
    self::assertShapedAsAReel($id, $listed['data'][1]);
  }

  /**
   * @param array<string, mixed> $shape
   */
  private static function assertShapedAsAReel(string $id, array $shape): void {
    self::assertSame([$id, 'video'], [$shape['id'], $shape['type']]);
    self::assertIsArray($shape['media']);
    self::assertSame(['url', 'fileName', 'alt', 'mimeType', 'duration', 'size', 'license'], \array_keys($shape['media']));
    self::assertSame(12, $shape['media']['duration']);
  }

  private function reel(): string {
    $id = $this->furnished();
    $this->database()->executeStatement("UPDATE resource SET type = 'video' WHERE uuid = ?", [$id]);
    $this->database()->executeStatement('UPDATE media SET kind = ? WHERE uuid = ?', ['{"type":"video","duration":12}', $id]);
    $this->forget();

    return $id;
  }
}
