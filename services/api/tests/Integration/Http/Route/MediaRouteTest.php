<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class MediaRouteTest extends HttpTestCase {
  use DrivesRoutes;

  private const string UNKNOWN_ID = '5c2d7e19-83a4-4f60-b1d2-7a9e4c06f312';

  private function upload(?string $token): int {
    $this->database();
    $headers = $token === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
    $this->client->request('POST', '/api/media', [], ['image' => $this->sampleImage()], $headers);

    return $this->client->getResponse()->getStatusCode();
  }

  #[Test]
  public function anUploadAnswersWithTheMediaLocation(): void {
    $this->bootActors();

    self::assertSame(201, $this->upload($this->ownerToken), $this->content());
    $id = $this->extractId($this->content());
    self::assertSame('media/' . $id, $this->client->getResponse()->headers->get('location'));
    self::assertSame($id, $this->answer('/api/media/' . $id)['id']);
  }

  #[Test]
  public function aGuestUploadAnswersWithoutALocation(): void {
    $this->setAccessSettings(['allowGuestUploads' => false]);
    self::assertSame(401, $this->upload(null));

    $this->setAccessSettings(['allowGuestUploads' => true]);
    self::assertSame(201, $this->upload(null), $this->content());
    self::assertFalse($this->client->getResponse()->headers->has('location'));
  }

  #[Test]
  public function theOwnerReadsTheDetailFieldsOfASingleMedia(): void {
    $this->bootActors();
    $image = $this->image();

    $detail = $this->answer('/api/media/' . $image);

    self::assertTrue($detail['supportsResize'] ?? null);
    self::assertTrue($detail['supportsFormatConversion'] ?? null);
    self::assertFalse($detail['isAnimated'] ?? null);
    self::assertIsString($detail['src'] ?? null);
    self::assertMatchesRegularExpression(\sprintf('#^(/api)?/media/%s\.png$#', $image), $detail['src']);
  }

  #[Test]
  public function aGuestReadsASingleMediaOnlyWhileItIsPublic(): void {
    $this->bootActors();
    $public = $this->image(true);
    $private = $this->image();
    $share = $this->createImageShare($this->ownerToken, $private);
    $this->publishShare($this->ownerToken, $share);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);

    self::assertSame($public, $this->answer('/api/media/' . $public, 'guest')['id']);
    self::assertSame(404, $this->call('GET', '/api/media/' . $private, 'guest'));

    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);
    self::assertContains($this->call('GET', '/api/media/' . $private, 'guest'), [401, 404]);
  }

  #[Test]
  public function onlyTheOwnerUpdatesAMedia(): void {
    $this->bootActors();
    $path = '/api/media/' . $this->image(true);
    $changes = ['description' => 'updated caption', 'alt' => 'A red bicycle'];

    self::assertSame(401, $this->call('PATCH', $path, 'guest', $changes), $this->content());
    self::assertSame(403, $this->call('PATCH', $path, 'nonOwner', $changes), $this->content());
    self::assertSame('', $this->answer($path)['description']);

    $this->succeed('PATCH', $path, 'owner', $changes);
    $detail = $this->answer($path);
    self::assertSame('updated caption', $detail['description']);
    self::assertIsArray($detail['media']);
    self::assertSame('A red bicycle', $detail['media']['alt']);
  }

  #[Test]
  public function onlyTheOwnerDeletesAMedia(): void {
    $this->bootActors();
    $image = $this->image(true);
    $path = '/api/media/' . $image;

    self::assertSame(401, $this->call('DELETE', $path, 'guest'), $this->content());
    self::assertSame(403, $this->call('DELETE', $path, 'nonOwner'), $this->content());
    self::assertSame(1, $this->countRowsByColumn('media', 'uuid', $image));

    $this->succeed('DELETE', $path);
    self::assertSame(404, $this->call('GET', $path));
  }

  #[Test]
  public function onlyAnAdminModeratesAMedia(): void {
    $this->bootActors();
    $image = $this->image(true);
    $path = '/api/admin/media/' . $image;

    self::assertSame(403, $this->call('PATCH', $path, 'owner', ['description' => 'moderated']), $this->content());
    self::assertSame(403, $this->call('DELETE', $path, 'nonOwner', []), $this->content());
    $this->succeed('PATCH', $path, 'admin', ['description' => 'moderated']);
    self::assertSame('moderated', $this->answer('/api/media/' . $image)['description']);

    $this->succeed('DELETE', $path, 'admin', []);
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $image));
  }

  #[Test]
  public function aBatchTagsMediaAndReportsEachId(): void {
    $this->bootActors();
    $own = $this->image();
    $this->database();
    $theirs = $this->uploadImage($this->nonOwnerToken, false);
    $tag = $this->tagged('reassigned');

    self::assertSame(200, $this->call('POST', '/api/media/batch/tags', 'owner', [
      'ids' => [$own, $theirs],
      'add' => [$tag],
    ]), $this->content());
    self::assertSame(
      ['processed' => [$own], 'failed' => [['id' => $theirs, 'reason' => 'forbidden']]],
      $this->responsePayload(),
    );
    self::assertSame([$tag], \array_column($this->data(\sprintf('/api/media/%s/tags', $own)), 'id'));
  }

  #[Test]
  public function aBatchDeletesTheNamedMediaAndReportsEachId(): void {
    $this->bootActors();
    $own = $this->image();
    $this->database();
    $theirs = $this->uploadImage($this->nonOwnerToken, false);

    self::assertSame(200, $this->call('POST', '/api/media/batch/delete', 'owner', [
      'ids' => [$own, $theirs, self::UNKNOWN_ID],
    ]), $this->content());
    self::assertSame(
      [
        'processed' => [$own],
        'failed' => [
          ['id' => $theirs, 'reason' => 'forbidden'],
          ['id' => self::UNKNOWN_ID, 'reason' => 'not_found'],
        ],
      ],
      $this->responsePayload(),
    );
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $own));
    self::assertSame(1, $this->countRowsByColumn('media', 'uuid', $theirs));
  }

  #[Test]
  #[TestWith(['tags'])]
  #[TestWith(['collections'])]
  #[TestWith(['visibility'])]
  #[TestWith(['delete'])]
  public function aGuestRunsNoBatch(string $operation): void {
    self::assertSame(401, $this->sendJson('POST', '/api/media/batch/' . $operation, null, ['ids' => [self::UNKNOWN_ID], 'isPublic' => true]));
  }

  #[Test]
  #[TestWith(['GET'])]
  #[TestWith(['PATCH'])]
  #[TestWith(['DELETE'])]
  public function aSingleMediaIsAddressedByAUuidOnly(string $method): void {
    $this->bootActors();

    self::assertContains($this->call($method, '/api/media/not-a-uuid'), [404, 405], $this->content());
  }

  #[Test]
  public function onlyAnAdminReadsMediaAnalytics(): void {
    $this->bootActors();
    $this->image();

    $data = $this->data('/api/analytics/media', 'admin');

    self::assertSame(1, \array_sum(\array_column($data, 'count')));
    self::assertSame(403, $this->call('GET', '/api/analytics/media'));
    self::assertSame(401, $this->call('GET', '/api/analytics/media', 'guest'));
  }
}
