<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\ReelKernel;

#[Group('sc-2141')]
final class MediaSubtypeTest extends HttpTestCase {
  use DrivesMedia;

  protected static ?string $class = null;

  #[\Override]
  protected static function getKernelClass(): string {
    return ReelKernel::class;
  }

  #[Test]
  #[TestWith(['image', 'owner'])]
  #[TestWith(['admin/image', 'admin'])]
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

    $this->succeed('PATCH', '/api/image/' . $id, $this->ownerToken, ['description' => null, 'license' => 'cc-by']);

    self::assertSame('cc-by', $this->column($id, 'license'));
  }

  #[Test]
  public function anotherKindOfMediaIsTagged(): void {
    $this->bootParties();
    $id = $this->reel();
    $added = $this->tag('added');

    $this->succeed('POST', \sprintf('/api/images/%s/tags/%s', $id, $added), $this->ownerToken);

    self::assertContains($added, $this->database()->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [$id]));
  }

  #[Test]
  public function theTagsOfAnotherKindOfMediaAreReassigned(): void {
    $this->bootParties();
    $id = $this->reel();
    $added = $this->tag('added');

    $this->succeed('PUT', '/api/images/batch', $this->ownerToken, ['assignments' => [$id => ['tagIds' => [$added]]]]);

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

    self::assertSame(self::consumed(self::nothing()), self::consumed($this->kept($id, $file)));
  }

  #[Test]
  public function purgingAUserDeletesMediaOfEveryKind(): void {
    $this->bootParties();
    $image = $this->furnished();
    $reel = $this->reel();
    $files = [$image => $this->file($image), $reel => $this->file($reel)];

    $this->succeed('DELETE', '/api/user/' . $this->ownerId, $this->adminToken);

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

  private function reel(): string {
    $id = $this->furnished();
    $this->database()->executeStatement("UPDATE resource SET type = 'video' WHERE uuid = ?", [$id]);
    $this->database()->executeStatement('UPDATE media SET kind = ? WHERE uuid = ?', ['{"type":"video","duration":12}', $id]);
    $this->forget();

    return $id;
  }
}
