<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Service\Upload\Stage\CommitUploadStage;
use Slink\Media\Application\Service\Upload\Stage\DescribeUploadStage;
use Slink\Image\Application\Service\Upload\Stage\ExifStrippingStage;
use Slink\Image\Application\Service\Upload\Stage\FormatConversionStage;
use Slink\Media\Application\Service\Upload\Stage\LoadPreferencesStage;
use Slink\Media\Application\Service\Upload\Stage\ResolveLicenseStage;
use Slink\Media\Application\Service\Upload\Stage\ResolveVisibilityStage;
use Slink\Image\Application\Service\Upload\Stage\SanitizationStage;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Video\Application\Service\Upload\Stage\StrippingStage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

class StageRegistryHygieneTest extends TestCase {
  /**
   * @return list<class-string<UploadStageInterface>>
   */
  private static function stageClasses(): array {
    return [
      LoadPreferencesStage::class,
      SanitizationStage::class,
      FormatConversionStage::class,
      ExifStrippingStage::class,
      StrippingStage::class,
      DescribeUploadStage::class,
      ResolveVisibilityStage::class,
      ResolveLicenseStage::class,
      CommitUploadStage::class,
    ];
  }

  /**
   * @param class-string<UploadStageInterface> $class
   */
  private static function priorityOf(string $class): int {
    $attributes = (new \ReflectionClass($class))->getAttributes(AsTaggedItem::class);

    self::assertNotEmpty(
      $attributes,
      \sprintf('Stage %s is missing its #[AsTaggedItem] priority attribute.', $class),
    );

    $priority = $attributes[0]->newInstance()->priority;

    self::assertIsInt($priority, \sprintf('Stage %s declares a non-integer priority.', $class));

    return $priority;
  }

  #[Test]
  public function everyStageDeclaresADistinctPriority(): void {
    $priorities = \array_map(self::priorityOf(...), self::stageClasses());

    $this->assertSame(
      \count($priorities),
      \count(\array_unique($priorities)),
      'Two upload stages declare the same #[AsTaggedItem] priority.',
    );
  }

  #[Test]
  public function canonicalStageSequenceHolds(): void {
    $stages = self::stageClasses();

    \usort(
      $stages,
      static fn(string $a, string $b): int => self::priorityOf($b) <=> self::priorityOf($a),
    );

    $shortNames = \array_map(
      static fn(string $class): string => (new \ReflectionClass($class))->getShortName(),
      $stages,
    );

    $this->assertSame([
      'LoadPreferencesStage',
      'SanitizationStage',
      'FormatConversionStage',
      'ExifStrippingStage',
      'StrippingStage',
      'DescribeUploadStage',
      'ResolveVisibilityStage',
      'ResolveLicenseStage',
      'CommitUploadStage',
    ], $shortNames);
  }

  #[Test]
  public function theVideoStrippingStageRunsBeforeTheUploadIsMeasured(): void {
    $priority = self::priorityOf(StrippingStage::class);

    $this->assertLessThan(self::priorityOf(LoadPreferencesStage::class), $priority);
    $this->assertGreaterThan(self::priorityOf(DescribeUploadStage::class), $priority);
  }
}
