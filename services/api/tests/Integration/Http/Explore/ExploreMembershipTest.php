<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\Access\VisibilityTest;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1716')]
#[Group('sc-1227')]
final class ExploreMembershipTest extends AccessTestCase {
  use DrivesExplore;

  private string $adminToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'allowGuestUploads' => true]);
    $this->adminToken = $this->bootAdmin();
  }

  /**
   * @return iterable<string, array{string, array<string, string>, ?string, bool, bool}>
   */
  public static function uploads(): iterable {
    yield 'signed in, private, manual' => ['owner', ['isPublic' => 'false'], null, false, false];
    yield 'signed in, public, manual' => ['owner', ['isPublic' => 'true'], null, false, true];
    yield 'signed in, preferring public, manual' => ['owner', ['isPublic' => 'false'], 'public', false, true];
    yield 'signed in, preferring private, manual' => ['owner', ['isPublic' => 'true'], 'private', false, false];
    yield 'guest, private, manual' => ['guest', ['isPublic' => 'false'], null, false, true];
    yield 'external, unspecified, manual' => ['external', [], null, false, false];
    yield 'external, public, manual' => ['external', ['isPublic' => 'true'], null, false, true];
    yield 'signed in, private, automatic' => ['owner', ['isPublic' => 'false'], null, true, true];
    yield 'signed in, public, automatic' => ['owner', ['isPublic' => 'true'], null, true, true];
    yield 'signed in, preferring private, automatic' => ['owner', ['isPublic' => 'false'], 'private', true, true];
    yield 'guest, private, automatic' => ['guest', ['isPublic' => 'false'], null, true, true];
    yield 'external, unspecified, automatic' => ['external', [], null, true, true];
    yield 'external, public, automatic' => ['external', ['isPublic' => 'true'], null, true, true];
  }

  /**
   * @param array<string, string> $fields
   */
  #[Test]
  #[DataProvider('uploads')]
  public function anUploadGetsAnExploreItemWhenItIsPublicOrAdmittedAutomatically(
    string $uploader,
    array $fields,
    ?string $preference,
    bool $automatic,
    bool $added,
  ): void {
    $published = $this->uploadImage($this->nonOwnerToken, true);
    $this->allowOnlyPublicImages($automatic);

    if ($preference !== null) {
      $this->prefer($preference);
    }

    $imageId = $this->uploadAs($uploader, $fields);

    $expected = [['resource_id' => $published, 'added_by' => $this->nonOwnerId]];

    if ($added) {
      $expected[] = ['resource_id' => $imageId, 'added_by' => $this->userId($uploader === 'external' ? 'owner' : $uploader)];
    }

    $items = $this->exploreItems();
    self::assertEqualsCanonicalizing($expected, \array_map(
      static fn (array $item): array => ['resource_id' => $item['resource_id'], 'added_by' => $item['added_by']],
      $items,
    ));

    foreach ($items as $item) {
      self::assertSame($item['root_id'], $item['feed_id']);
      self::assertNull($item['group_id']);
    }

    self::assertEqualsCanonicalizing(\array_column($expected, 'resource_id'), $this->exploreList());
  }

  #[Test]
  #[DataProviderExternal(VisibilityTest::class, 'publicChecks')]
  public function theExploreItemAloneOpensAnImage(string $actor, string $method, string $path, int $open, int $refused): void {
    $added = $this->uploadImage($this->ownerToken, false);
    $removed = $this->uploadImage($this->ownerToken, true);
    $this->insertExploreItem($added);
    $this->deleteExploreItem($removed);

    self::assertSame($open, $this->statusOf($actor, $method, $path, $added));
    self::assertSame($refused, $this->statusOf($actor, $method, $path, $removed));
  }

  #[Test]
  public function everyImageResponseAndTheListFollowTheExploreItem(): void {
    $added = $this->uploadImage($this->ownerToken, false);
    $removed = $this->uploadImage($this->ownerToken, true);
    $this->insertExploreItem($added);
    $this->deleteExploreItem($removed);
    $expected = [$added => true, $removed => false];

    self::assertSame([$added], $this->exploreList());
    self::assertSame([$added], $this->exploreList($this->nonOwnerToken));

    foreach ($expected as $imageId => $isPublic) {
      self::assertSame($isPublic, $this->reportedPublic($imageId, $this->ownerToken));
    }

    self::assertEquals($expected, $this->publicFlags('/api/media?limit=10'));
    self::assertEquals([$added => true], $this->publicFlags('/api/feeds/explore/items'));
  }

  #[Test]
  public function changingTheSettingChangesNoItemAndNeverListsAPrivateImage(): void {
    $published = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    $items = $this->exploreItems();
    self::assertSame([$published], \array_column($items, 'resource_id'));

    foreach ([true, false, true] as $enabled) {
      $this->allowOnlyPublicImages($enabled);

      self::assertSame($items, $this->exploreItems());
      self::assertSame([$published], $this->exploreList());
      self::assertSame([$published], $this->exploreList($this->ownerToken));
      self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s', $private)));
    }
  }

  #[Test]
  #[TestWith(['DELETE', '/api/media/%s', false])]
  #[TestWith(['DELETE', '/api/admin/media/%s', true])]
  #[TestWith(['POST', '/api/media/batch/delete', false])]
  public function deletingAPublishedImageRemovesItsExploreItem(string $method, string $path, bool $asAdmin): void {
    $kept = $this->uploadImage($this->ownerToken, true);
    $deleted = $this->uploadImage($this->ownerToken, true);
    self::assertEqualsCanonicalizing([$kept, $deleted], $this->explored());
    $token = $this->ownerToken;

    if ($asAdmin) {
      $token = $this->adminToken;
    }

    $this->forgetLoadedRows();
    self::assertContains($this->sendJson($method, \sprintf($path, $deleted), $token, ['ids' => [$deleted]]), [200, 204]);

    self::assertSame([$kept], $this->explored());
    self::assertSame([$kept], $this->exploreList());
  }

  private function prefer(string $visibility): void {
    self::assertContains(
      $this->sendJson('PATCH', '/api/user/preferences', $this->ownerToken, ['media.defaultVisibility' => $visibility]),
      [200, 204],
    );
  }

  /**
   * @param array<string, string> $fields
   */
  private function uploadAs(string $uploader, array $fields): string {
    $this->forgetLoadedRows();

    if ($uploader === 'guest') {
      $this->client->request('POST', '/api/media', $fields, ['image' => $this->sampleImage()]);
    } elseif ($uploader === 'external') {
      $this->uploadImageWithFields($this->createApiKey($this->ownerToken)['key'], $fields, '/api/external/upload');
    } else {
      $this->uploadImageWithFields($this->ownerToken, $fields);
    }

    $response = $this->client->getResponse();
    self::assertContains($response->getStatusCode(), [200, 201], (string) $response->getContent());

    return $this->extractId((string) $response->getContent());
  }

  private function statusOf(string $actor, string $method, string $path, string $imageId): int {
    $this->forgetLoadedRows();
    $body = null;

    if ($method === 'POST' && \str_ends_with($path, 'comments')) {
      $body = ['content' => 'a comment'];
    }

    $token = null;

    if ($actor === 'nonOwner') {
      $token = $this->nonOwnerToken;
    }

    return $this->sendJson($method, \sprintf($path, $imageId), $token, $body);
  }

  /**
   * @return array<string, bool>
   */
  private function publicFlags(string $path): array {
    $this->forgetLoadedRows();
    self::assertSame(200, $this->sendJson('GET', $path, $this->ownerToken));
    /** @var list<array{id: string, isPublic: bool}|array{resource: array{id: string, isPublic: bool}}> $rows */
    $rows = $this->responsePayload()['data'];
    $flags = [];

    foreach ($rows as $row) {
      if (\array_key_exists('resource', $row)) {
        $flags[$row['resource']['id']] = $row['resource']['isPublic'];
      } else {
        $flags[$row['id']] = $row['isPublic'];
      }
    }

    return $flags;
  }
}
