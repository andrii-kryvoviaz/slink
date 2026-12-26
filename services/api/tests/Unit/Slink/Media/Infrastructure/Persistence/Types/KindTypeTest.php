<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Infrastructure\Persistence\Types;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Infrastructure\Persistence\Types\KindType;

final class KindTypeTest extends TestCase {
  #[Test]
  #[TestWith([800, 600])]
  #[TestWith([0, 0])]
  public function aPictureIsReadBackAsItWasStored(int $width, int $height): void {
    $type = new KindType();
    $platform = new SQLitePlatform();

    $stored = $type->convertToDatabaseValue(new Image($width, $height), $platform);

    self::assertSame(\sprintf('{"type":"image","width":%d,"height":%d}', $width, $height), $stored);
    self::assertEquals(new Image($width, $height), $type->convertToPHPValue($stored, $platform));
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
