<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service\Upload;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\Upload\Stage\ExifStrippingStage;
use Slink\Image\Application\Service\Upload\Stage\FormatConversionStage;
use Slink\Image\Application\Service\Upload\Stage\ResolveExifPolicyStage;
use Slink\Image\Application\Service\Upload\Stage\SanitizationStage;
use Slink\Resource\Domain\Enum\ResourceType;

#[Group('sc-1228')]
final class ImageStageTypesTest extends TestCase {
  /**
   * @param class-string $stage
   */
  #[Test]
  #[TestWith([ResolveExifPolicyStage::class])]
  #[TestWith([SanitizationStage::class])]
  #[TestWith([FormatConversionStage::class])]
  #[TestWith([ExifStrippingStage::class])]
  public function anImageStageAppliesToImagesOnly(string $stage): void {
    $instance = new \ReflectionClass($stage)->newInstanceWithoutConstructor();

    self::assertTrue($this->ask($instance, 'appliesTo', ResourceType::Image));
    self::assertFalse($this->ask($instance, 'appliesTo', ResourceType::Video));
  }

  private function ask(object $subject, string $method, mixed ...$arguments): mixed {
    return $subject->$method(...$arguments);
  }
}
