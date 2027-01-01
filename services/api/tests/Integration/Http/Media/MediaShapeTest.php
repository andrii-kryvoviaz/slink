<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesListing;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\VideoFixtures;

#[Group('sc-1222')]
final class MediaShapeTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;
  use VideoFixtures;

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('media-shape-owner@local.test', 'mediashapeowner', self::PASSWORD);
    $this->ownerToken = $this->login('mediashapeowner', self::PASSWORD);
  }

  #[Test]
  public function anOwnedImageCarriesItsUpdateTimeAndTheCollectionsItIsIn(): void {
    $this->database();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $this->describe($this->ownerToken, $imageId, 'edited once');
    $collectionId = $this->createCollection($this->ownerToken);
    $this->database();
    $this->added($this->ownerToken, $collectionId, $imageId);
    $this->database();

    $row = $this->listing('/api/media', $this->ownerToken)['data'][0];

    self::assertSame($imageId, $row['id']);
    self::assertIsArray($row['updatedAt']);
    self::assertIsInt($row['updatedAt']['timestamp']);
    self::assertSame([['id' => $collectionId, 'name' => 'functional-collection']], $row['collections']);
  }

  #[Test]
  public function aVideoCarriesItsDurationBesideWhatAnImageCarries(): void {
    $this->database();
    $video = $this->uploadVideo($this->ownerToken, $this->uploadedVideo('clip.webm', 'video/webm'));
    $image = $this->uploadImage($this->ownerToken, true);
    $this->database();

    $rows = array_column($this->listing('/api/media', $this->ownerToken)['data'], null, 'id');

    self::assertSame(['video', 'image'], [$rows[$video]['type'], $rows[$image]['type']]);
    self::assertSame(['duration', 'poster'], array_values(array_diff(array_keys($rows[$video]['media']), array_keys($rows[$image]['media']))));
    self::assertSame([], array_diff(array_keys($rows[$image]['media']), array_keys($rows[$video]['media'])));
    self::assertSame(
      ['mimeType' => 'video/webm', 'width' => 240, 'height' => 136],
      array_intersect_key($rows[$video]['media'], ['mimeType' => true, 'width' => true, 'height' => true]),
    );
    self::assertEqualsWithDelta(2.0, $rows[$video]['media']['duration'], 0.1);
    self::assertSame('pending', $rows[$video]['media']['poster']);
  }

  #[Test]
  public function anOwnedImageTagsCarryTheirPathAndDepth(): void {
    $this->database();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $parentId = $this->createTag($this->ownerToken, 'boats');
    $this->database();
    self::assertSame(201, $this->sendJson('POST', '/api/tags', $this->ownerToken, ['name' => 'sails', 'parentId' => $parentId]));
    $childId = $this->extractId((string) $this->client->getResponse()->getContent());
    $this->tag($this->ownerToken, $imageId, $childId);
    $this->database();

    $row = $this->listing('/api/media?includeTags=1', $this->ownerToken)['data'][0];
    $tags = array_column($row['tags'], null, 'id');

    self::assertArrayHasKey($childId, $tags);
    self::assertFalse($tags[$childId]['isRoot']);
    self::assertSame(2, $tags[$childId]['depth']);
    self::assertArrayHasKey('path', $tags[$childId]);
    self::assertArrayHasKey('resourceCount', $tags[$childId]);
  }
}
