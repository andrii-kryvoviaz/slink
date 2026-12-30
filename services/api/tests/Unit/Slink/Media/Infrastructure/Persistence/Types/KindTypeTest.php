<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Infrastructure\Persistence\Types;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Infrastructure\Persistence\Types\KindType;

final class KindTypeTest extends TestCase {
  #[Test]
  #[TestWith([new Dimensions(800, 600), '{"type":"image","width":800,"height":600}'])]
  #[TestWith([null, '{"type":"image","width":0,"height":0}'])]
  public function aPictureIsReadBackAsItWasStored(?Dimensions $dimensions, string $expected): void {
    $type = new KindType();
    $platform = new SQLitePlatform();

    $stored = $type->convertToDatabaseValue(new Image($dimensions), $platform);

    self::assertSame($expected, $stored);
    self::assertEquals(new Image($dimensions), $type->convertToPHPValue($stored, $platform));
  }

  #[Test]
  #[TestWith(['{"type":"hologram","width":8,"height":6}', 'The media kind {"type":"hologram","width":8,"height":6} has no known type.'])]
  #[TestWith(['{"type":"collection"}', 'The media kind {"type":"collection"} has no known type.'])]
  #[TestWith(['{"width":8,"height":6}', 'The media kind {"width":8,"height":6} has no known type.'])]
  #[TestWith(['{"type":"image","height":6}', 'The media kind {"type":"image","height":6} has no valid width.'])]
  #[TestWith(['{"type":"image","width":8,"height":null}', 'The media kind {"type":"image","width":8,"height":null} has no valid height.'])]
  #[TestWith([null, 'The media kind [] has no known type.'])]
  public function aDamagedKindIsRefusedWithItsReason(?string $stored, string $reason): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage($reason);

    new KindType()->convertToPHPValue($stored, new SQLitePlatform());
  }

  #[Test]
  public function onlyAKindIsStored(): void {
    $this->expectException(\InvalidArgumentException::class);

    new KindType()->convertToDatabaseValue(['type' => 'image'], new SQLitePlatform());
  }
}
