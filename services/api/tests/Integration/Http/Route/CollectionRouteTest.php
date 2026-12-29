<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class CollectionRouteTest extends HttpTestCase {
  use DrivesRoutes;

  #[Test]
  public function aSignedInUserCreatesAndReadsACollection(): void {
    $this->bootActors();

    self::assertSame(401, $this->call('POST', '/api/collections', 'guest', ['name' => 'stray']));
    self::assertContains($this->call('POST', '/api/collections', 'owner', ['name' => 'harbour']), [200, 201], $this->content());
    $id = $this->extractId($this->content());

    $collection = $this->answer('/api/collections/' . $id)['data'];
    self::assertIsArray($collection);
    self::assertSame($id, $collection['id']);
    self::assertSame('harbour', $collection['collection']['name'] ?? null);
    self::assertSame($this->ownerId, $collection['owner']['id'] ?? null);
    self::assertSame(404, $this->call('GET', '/api/collections/' . $id, 'nonOwner'));
  }

  #[Test]
  public function onlyTheOwnerRenamesACollectionByItsPath(): void {
    $this->bootActors();
    $path = '/api/collections/' . $this->collection();

    self::assertSame(401, $this->call('PATCH', $path, 'guest', ['name' => 'renamed']), $this->content());
    self::assertSame(403, $this->call('PATCH', $path, 'nonOwner', ['name' => 'renamed']), $this->content());
    self::assertSame(200, $this->call('PATCH', $path, 'owner', ['name' => 'renamed']), $this->content());
    self::assertSame(['renamed'], \array_column(\array_column($this->data('/api/collections'), 'collection'), 'name'));
  }

  #[Test]
  public function onlyTheOwnerDeletesACollectionByItsPath(): void {
    $this->bootActors();
    $image = $this->image();
    $id = $this->collection($image);
    $path = '/api/collections/' . $id;

    self::assertSame(401, $this->call('DELETE', $path, 'guest'), $this->content());
    self::assertSame(403, $this->call('DELETE', $path, 'nonOwner'), $this->content());
    self::assertSame([$id], \array_column($this->data('/api/collections'), 'id'));

    $this->succeed('DELETE', $path);
    self::assertSame([], $this->data('/api/collections'));
    self::assertSame(1, $this->countRowsByColumn('media', 'uuid', $image));
  }

  #[Test]
  public function theListingCarriesTheCoverUrl(): void {
    $this->bootActors();
    $id = $this->collection($this->image());

    $row = $this->data('/api/collections')[0];

    self::assertIsArray($row['collection']);
    self::assertSame(\sprintf('/api/collections/%s/cover', $id), \parse_url((string) $row['collection']['coverUrl'], PHP_URL_PATH));
    self::assertArrayNotHasKey('coverImage', $row);
    self::assertArrayNotHasKey('coverImage', $row['collection']);
    self::assertSame(200, $this->call('GET', $row['collection']['coverUrl']));
    self::assertSame('image/avif', $this->client->getResponse()->headers->get('content-type'));
  }

  #[Test]
  public function coverAndDownloadOfAPrivateCollectionAreForItsOwner(): void {
    $this->bootActors();
    $base = '/api/collections/' . $this->collection($this->image());

    self::assertSame(200, $this->call('GET', $base . '/download'));
    self::assertStringStartsWith('PK', $this->client->getInternalResponse()->getContent());

    foreach (['nonOwner', 'guest'] as $actor) {
      self::assertSame(404, $this->call('GET', $base . '/cover', $actor), $actor);
      self::assertSame(404, $this->call('GET', $base . '/download', $actor), $actor);
    }
  }

  #[Test]
  public function aSharedCollectionIsReadThroughItsCollectionAndFeed(): void {
    $this->bootActors();
    $image = $this->image();
    $id = $this->collection($image);
    $share = $this->createCollectionShare($this->ownerToken, $id);
    $this->publishShare($this->ownerToken, $share);

    $collection = $this->answer('/api/collections/' . $id, 'guest')['data'];
    self::assertIsArray($collection);
    self::assertSame($id, $collection['id']);
    self::assertSame(
      [$image],
      \array_column(\array_column($this->data(\sprintf('/api/feeds/%s/items', $id), 'guest'), 'resource'), 'id'),
    );
  }
}
