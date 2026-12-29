<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class OwnerDetailTest extends HttpTestCase {
  use DrivesRoutes;

  #[Test]
  public function theOwnerDetailIsTheItemShapeWithTheFourDetailFields(): void {
    $this->bootActors();
    $image = $this->image(true);
    $this->succeed('PATCH', '/api/media/' . $image, 'owner', ['description' => 'harbour']);

    $detail = $this->answer('/api/media/' . $image);
    $item = $this->answer('/api/media/' . $image, 'nonOwner');

    self::assertIsArray($detail['createdAt']);
    self::assertIsInt($detail['createdAt']['timestamp'] ?? null);
    self::assertIsString($detail['createdAt']['formattedDate'] ?? null);
    self::assertIsArray($detail['updatedAt']);
    self::assertSame($item['createdAt'], $detail['createdAt']);
    self::assertSame($item['updatedAt'], $detail['updatedAt']);
    self::assertEqualsCanonicalizing(
      ['collections', 'supportsResize', 'supportsFormatConversion', 'isAnimated', 'src'],
      \array_values(\array_diff(\array_keys($detail), \array_keys($item))),
    );
  }

  #[Test]
  public function theOwnerDetailIsPublicOnlyWhileTheMediaIsInExplore(): void {
    $this->bootActors();
    $image = $this->image();
    $path = '/api/media/' . $image;

    self::assertFalse($this->answer($path)['isPublic']);

    $this->succeed('POST', '/api/feeds/explore/items', 'owner', ['resourceIds' => [$image]]);
    self::assertTrue($this->answer($path)['isPublic']);

    $this->succeed('DELETE', '/api/feeds/explore/items', 'owner', ['resourceIds' => [$image]]);
    self::assertFalse($this->answer($path)['isPublic']);
  }

  #[Test]
  public function theOwnerDetailCountsTheViewsOfTheResource(): void {
    $this->bootActors();
    $image = $this->image(true);
    $this->database()->executeStatement('UPDATE resource SET views = 7 WHERE uuid = ?', [$image]);

    self::assertSame(7, $this->answer('/api/media/' . $image)['views']);
  }
}
