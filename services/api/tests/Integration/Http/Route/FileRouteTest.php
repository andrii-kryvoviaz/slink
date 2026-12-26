<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class FileRouteTest extends HttpTestCase {
  use DrivesRoutes;

  /**
   * @return array{int, ?string, string}
   */
  private function file(string $path, string $actor = 'guest'): array {
    $status = $this->call('GET', $path, $actor);

    if ($status !== 200) {
      return [$status, null, ''];
    }

    return [$status, $this->client->getResponse()->headers->get('content-type'), $this->client->getInternalResponse()->getContent()];
  }

  private function assertServedByBoth(string $path, string $actor, int $status): void {
    $old = $this->file('/api/image/' . $path, $actor);

    self::assertSame($status, $old[0], $actor . ' /api/image/' . $path);
    self::assertSame($old, $this->file('/api/media/' . $path, $actor), $actor . ' /api/media/' . $path);
  }

  private function target(string $share): string {
    $target = $this->database()->fetchOne('SELECT target_url FROM share WHERE uuid = ?', [$share]);
    self::assertIsString($target);

    return $target;
  }

  private function shared(string $imageId, string $query = ''): string {
    self::assertSame(201, $this->call('POST', \sprintf('/api/media/%s/shares%s', $imageId, $query)), $this->content());

    return $this->extractId($this->content());
  }

  #[Test]
  public function aPrivateFileIsServedToTheSamePeopleOnBothPaths(): void {
    $this->bootActors();
    $image = $this->image();

    $this->assertServedByBoth($image . '.png', 'owner', 200);
    $this->assertServedByBoth($image . '.png', 'nonOwner', 404);
    $this->assertServedByBoth($image . '.png', 'guest', 404);
    $this->assertServedByBoth('public/' . $image . '.png', 'guest', 401);
  }

  #[Test]
  public function aPublicFileIsServedOnBothPublicPaths(): void {
    $this->bootActors();
    $image = $this->image(true);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);

    $this->assertServedByBoth('public/' . $image . '.png', 'guest', 200);
    $this->assertServedByBoth($image . '.png', 'owner', 200);
  }

  #[Test]
  public function aSharedCollectionServesItsFilesOnBothPaths(): void {
    $this->bootActors();
    $image = $this->image();
    $collection = $this->collection($image);
    $path = \sprintf('collection/%s/items/%s.png', $collection, $image);

    $this->assertServedByBoth($path, 'guest', 404);

    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collection));

    $this->assertServedByBoth($path, 'guest', 200);
  }

  #[Test]
  public function aNewImageShareTargetsTheMediaPathAndItsSignedLinkStaysValidOnBoth(): void {
    $this->bootActors();
    $image = $this->image(true);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $plain = $this->shared($image);
    $variant = $this->shared($image, '?width=1&format=jpg');

    self::assertSame(\sprintf('/media/%s.png', $image), $this->target($plain));
    self::assertMatchesRegularExpression(\sprintf('#^/media/%s\.jpg\?width=1&s=[0-9a-f]{64}$#', $image), $this->target($variant));

    $this->succeed('PUT', \sprintf('/api/share/%s/publish', $variant));
    $signed = \substr($this->target($variant), \strlen('/media/'));

    $this->assertServedByBoth($signed, 'guest', 200);
  }

  #[Test]
  #[TestWith([''])]
  #[TestWith(['?width=1&format=jpg'])]
  public function sharingAVariantAgainReusesAShareStoredWithTheOldTarget(string $query): void {
    $this->bootActors();
    $image = $this->image();
    $share = $this->shared($image, $query);
    $stored = \preg_replace('#^/media/#', '/image/', $this->target($share));
    $this->database()->executeStatement('UPDATE share SET target_url = ? WHERE uuid = ?', [$stored, $share]);

    self::assertSame(200, $this->call('POST', \sprintf('/api/media/%s/shares%s', $image, $query)), $this->content());

    self::assertSame($share, $this->responsePayload()['shareId']);
    self::assertSame($stored, $this->target($share));
    self::assertSame(1, $this->countRowsByColumn('share', 'resource_id', $image));
  }

  #[Test]
  public function aCollectionShareKeepsTargetingThePublicPage(): void {
    $this->bootActors();
    $collection = $this->collection($this->image());
    $share = $this->createCollectionShare($this->ownerToken, $collection);

    self::assertSame('/collection/' . $collection, $this->target($share));
  }

  #[Test]
  public function generatedFileLinksUseTheMediaPath(): void {
    $this->bootActors();
    $private = $this->image();
    $public = $this->image(true);
    $collection = $this->collection($private);
    $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $private));

    $mediaUrl = function (string $imageId): string {
      $media = $this->answer('/api/media/' . $imageId)['media'];
      self::assertIsArray($media);
      self::assertIsString($media['url']);

      return $media['url'];
    };

    self::assertMatchesRegularExpression(\sprintf('#^(/api)?/media/%s\.png$#', $private), $mediaUrl($private));
    self::assertMatchesRegularExpression(\sprintf('#^(/api)?/media/public/%s\.png$#', $public), $mediaUrl($public));

    $item = $this->data(\sprintf('/api/feeds/%s/items', $collection))[0]['resource'] ?? null;
    self::assertIsArray($item);
    self::assertIsArray($item['media']);
    self::assertIsString($item['media']['url']);
    self::assertMatchesRegularExpression(
      \sprintf('#^(/api)?/media/collection/%s/items/%s\.png$#', $collection, $private),
      $item['media']['url'],
    );

    $shareable = $this->data('/api/shares')[0]['shareable'] ?? null;
    self::assertIsArray($shareable);
    self::assertIsString($shareable['previewUrl']);
    self::assertMatchesRegularExpression(\sprintf('#^(/api)?/media/%s\.png$#', $private), $shareable['previewUrl']);
  }

  #[Test]
  public function anExternalUploadAnswersWithMediaLinks(): void {
    $this->saveSettings('share', ['enableUrlShortening' => false]);
    $this->createUser('external@local.test', 'externaluser', self::PASSWORD);
    $key = $this->createApiKey($this->login('externaluser', self::PASSWORD))['key'];

    $this->client->request('POST', '/api/external/upload', [], ['image' => $this->sampleImage()], ['HTTP_AUTHORIZATION' => 'Bearer ' . $key]);

    self::assertSame(201, $this->client->getResponse()->getStatusCode(), $this->content());
    $answer = $this->responsePayload();
    self::assertSame(['url', 'thumbnailUrl', 'id'], \array_keys($answer));
    self::assertIsString($answer['url']);
    self::assertIsString($answer['thumbnailUrl']);
    self::assertMatchesRegularExpression('#^media/[^/?]+\.png$#', $answer['url']);
    self::assertStringStartsWith($answer['url'] . '?width=300&height=300&crop=1&s=', $answer['thumbnailUrl']);
  }
}
