<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Service\Upload\Stage\ResolveExifPolicyStage;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\User\Domain\Enum\ExifMetadataPreference;
use Slink\User\Domain\ValueObject\UserPreferences;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\MemoryProvider;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class ResolveExifPolicyStageTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @return array<string, array{ExifMetadataPreference, bool, bool}>
   */
  public static function exifPolicyMatrixProvider(): array {
    return [
      'keep override, server strip' => [ExifMetadataPreference::Keep, true, false],
      'keep override, server keep' => [ExifMetadataPreference::Keep, false, false],
      'strip override, server strip' => [ExifMetadataPreference::Strip, true, true],
      'strip override, server keep' => [ExifMetadataPreference::Strip, false, true],
      'default follows server strip' => [ExifMetadataPreference::Default, true, true],
      'default follows server keep' => [ExifMetadataPreference::Default, false, false],
    ];
  }

  /**
   * @throws Exception
   */
  #[Test]
  #[DataProvider('exifPolicyMatrixProvider')]
  public function itResolvesStripExifMetadataPolicy(ExifMetadataPreference $preference, bool $serverStrip, bool $expected): void {
    $configProvider = new MemoryProvider(['image.stripExifMetadata' => $serverStrip]);

    $stage = new ResolveExifPolicyStage($configProvider);

    $file = $this->createStub(File::class);
    $preferences = UserPreferences::fromPayload(['image.stripExifMetadataOverride' => $preference->value]);
    $context = $this->contextWithPreferences($file, $preferences);

    $result = $stage->process($context);

    $this->assertSame($expected, $result->stripExifMetadata());
  }

  #[Test]
  public function itAppliesToImagesAndVideos(): void {
    $file = $this->createStub(File::class);
    $stage = new ResolveExifPolicyStage(new MemoryProvider());

    $this->assertTrue($stage->appliesTo($this->contextWithStripExifMetadata($file, true, ImageFormat::JPEG)));
    $this->assertTrue($stage->appliesTo($this->contextWithStripExifMetadata($file, true, VideoFormat::MP4)));
  }
}
