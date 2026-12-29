<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Media;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1022')]
final class FormatSupportTest extends HttpTestCase {
  /**
   * @return iterable<string, array{class-string<Format>}>
   */
  public static function families(): iterable {
    $files = \glob(\dirname(__DIR__, 4) . '/src/Slink/Media/Domain/Format/*.php') ?: [];

    foreach ($files as $file) {
      $name = \pathinfo($file, PATHINFO_FILENAME);
      $class = 'Slink\\Media\\Domain\\Format\\' . $name;

      if (\enum_exists($class) && \is_a($class, Format::class, true)) {
        yield $name => [$class];
      }
    }
  }

  /**
   * @param class-string<Format> $family
   */
  #[Test]
  #[DataProvider('families')]
  public function theTypeOfEveryFormatHasAnAnalyzerAndAResourceAdapter(string $family): void {
    $formats = static::getContainer()->get(KnownFormats::class);
    $adapters = static::getContainer()->get(ResourceAdapterLocator::class);
    self::assertInstanceOf(KnownFormats::class, $formats);
    self::assertInstanceOf(ResourceAdapterLocator::class, $adapters);

    self::assertContains($family, $formats->families());

    foreach ($family::cases() as $format) {
      self::assertSame(Media::class, $adapters->get($format->type())->resourceClass());
    }
  }
}
