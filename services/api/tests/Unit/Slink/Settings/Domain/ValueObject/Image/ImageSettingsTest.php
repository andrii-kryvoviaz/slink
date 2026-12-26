<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Domain\ValueObject\Image;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\ValueObject\Image\ImageSettings;

#[Group('sc-1227')]
final class ImageSettingsTest extends TestCase {
  #[Test]
  public function itKeepsOnlyTheImageProcessingRules(): void {
    $rules = [
      'stripExifMetadata' => false,
      'compressionQuality' => 66,
      'targetFormat' => 'png',
      'forceFormatConversion' => true,
      'convertAnimatedImages' => true,
    ];

    $settings = ImageSettings::fromPayload([
      ...$rules,
      'maxSize' => '7M',
      'chunkSize' => '4M',
      'allowedFormats' => -1,
      'allowOnlyPublicImages' => true,
      'enableDeduplication' => false,
      'enableLicensing' => true,
    ]);

    $this->assertEquals($rules, $settings->toPayload());
    $this->assertSame(SettingCategory::Image, $settings->getSettingsCategory());
  }
}
