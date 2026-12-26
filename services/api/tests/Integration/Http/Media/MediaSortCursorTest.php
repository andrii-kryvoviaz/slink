<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesListing;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class MediaSortCursorTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('media-cursor-owner@local.test', 'mediacursorowner', self::PASSWORD);
    $this->ownerToken = $this->login('mediacursorowner', self::PASSWORD);
  }

  #[Test]
  #[TestWith(['createdAt', 'desc'])]
  #[TestWith(['createdAt', 'asc'])]
  #[TestWith(['views', 'desc'])]
  #[TestWith(['views', 'asc'])]
  #[TestWith(['fileName', 'asc'])]
  public function followingNextUnderASortReturnsEachImageOnceInTheOrderOfOnePage(string $orderBy, string $order): void {
    $this->database();

    foreach ([3, 1, 3, 2, 5] as $views) {
      $imageId = $this->uploadImage($this->ownerToken, true);
      $this->setViews($imageId, $views);
    }

    $query = 'orderBy=' . $orderBy . '&order=' . $order;
    $single = $this->listing('/api/media?limit=10&' . $query, $this->ownerToken)['data'];
    $pages = $this->pages('/api/media?limit=2&' . $query, $this->ownerToken);
    $flattened = $this->flatten($pages);

    self::assertSame([2, 2, 1], $this->sizes($pages));
    self::assertSame(array_column($single, 'id'), array_column($flattened, 'id'));
    self::assertCount(5, array_unique(array_column($flattened, 'id')));
  }

  #[Test]
  #[TestWith(['size'])]
  #[TestWith(['attributes.createdAt'])]
  public function anUnknownSortIsRefusedInTheNameOfItsField(string $orderBy): void {
    $status = $this->apiRequest('GET', '/api/media?orderBy=' . $orderBy, $this->ownerToken);
    /** @var array{error: array{violations: list<array{property: string}>}} $payload */
    $payload = $this->responsePayload();

    self::assertSame(404, $status);
    self::assertSame(['orderBy'], \array_column($payload['error']['violations'], 'property'));
  }

  #[Test]
  #[TestWith(['desc'])]
  #[TestWith(['asc'])]
  public function followingNextByUpdatedAtReturnsEachImageOnceInTheOrderOfOnePage(string $order): void {
    $clock = self::mockTime();
    $this->database();
    $imageIds = [];

    for ($index = 0; $index < 6; $index++) {
      $imageIds[] = $this->uploadImage($this->ownerToken, true);
    }

    foreach ([3, 0, 4, 1] as $position => $index) {
      if ($position !== 2) {
        $clock->sleep(2);
      }

      $this->describe($this->ownerToken, $imageIds[$index], 'edit ' . $position);
    }

    $query = 'orderBy=updatedAt&order=' . $order;
    $single = $this->listing('/api/media?limit=10&' . $query, $this->ownerToken)['data'];
    $pages = $this->pages('/api/media?limit=1&' . $query, $this->ownerToken);

    self::assertSame([1, 1, 1, 1, 1, 1], $this->sizes($pages));
    self::assertCount(6, array_unique(array_column($single, 'id')));
    self::assertSame(array_column($single, 'id'), array_column($this->flatten($pages), 'id'));
  }

  #[Test]
  #[TestWith(['/api/media', 'abc'])]
  #[TestWith(['/api/media', '2026-13-01 00:00:00.000000'])]
  #[TestWith(['/api/media', 5])]
  #[TestWith(['/api/media', 'abc'])]
  #[TestWith(['/api/media', '2026-02-30 00:00:00.000000'])]
  public function anUpdatedAtCursorWhoseKeyIsNotADateStartsTheListInsteadOfFailing(string $path, string|int $key): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $token = null;

    if ($path === '/api/media') {
      $token = $this->ownerToken;
    }

    foreach (['first', 'second'] as $description) {
      $this->database();
      $this->describe($this->ownerToken, $this->uploadImage($this->ownerToken, true), $description);
    }

    $cursor = base64_encode(json_encode(['key' => $key, 'id' => 'x'], JSON_THROW_ON_ERROR));
    $query = $path . '?orderBy=updatedAt';
    $first = $this->listing($query, $token);
    $malformed = $this->listing($query . '&cursor=' . rawurlencode($cursor), $token);

    self::assertCount(2, $first['data']);
    self::assertSame(array_column($first['data'], 'id'), array_column($malformed['data'], 'id'));
  }
}
