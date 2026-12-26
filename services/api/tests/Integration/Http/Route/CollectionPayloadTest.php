<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class CollectionPayloadTest extends HttpTestCase {
  use DrivesRoutes;

  #[Test]
  #[TestWith(['name', 101])]
  #[TestWith(['description', 501])]
  public function aTooLongTextIsRefusedWithItsViolation(string $field, int $length): void {
    $this->bootActors();
    $path = '/api/collections/' . $this->collection();
    $before = $this->answer($path);

    self::assertSame(422, $this->call('PATCH', $path, 'owner', [$field => \str_repeat('a', $length)]), $this->content());
    self::assertSame([$field], $this->violatedProperties());
    self::assertSame($before, $this->answer($path));
  }

  #[Test]
  #[TestWith(['PATCH'])]
  #[TestWith(['DELETE'])]
  public function aMalformedIdIsRefusedWithItsViolation(string $method): void {
    $this->bootActors();

    self::assertSame(422, $this->call($method, '/api/collections/not-a-uuid', 'owner', ['name' => 'harbour']), $this->content());
    self::assertSame(['id'], $this->violatedProperties());
  }

  #[Test]
  public function theIdInThePathWinsOverAnIdInTheBody(): void {
    $this->bootActors();
    $named = $this->collection();
    $other = $this->collection();
    $before = $this->answer('/api/collections/' . $other);

    $this->succeed('PATCH', '/api/collections/' . $named, 'owner', ['id' => $other, 'name' => 'harbour']);
    self::assertSame('harbour', \array_column($this->data('/api/collections'), 'collection', 'id')[$named]['name'] ?? null);
    self::assertSame($before, $this->answer('/api/collections/' . $other));

    $this->succeed('DELETE', '/api/collections/' . $named, 'owner', ['id' => $other]);
    self::assertSame(404, $this->call('GET', '/api/collections/' . $named));
    self::assertSame($before, $this->answer('/api/collections/' . $other));
  }

  #[Test]
  public function deletingWithItsImagesRemovesThem(): void {
    $this->bootActors();
    $image = $this->image();
    $collection = $this->collection($image);

    $this->succeed('DELETE', '/api/collections/' . $collection, 'owner', ['deleteImages' => true]);

    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $image));
  }
}
