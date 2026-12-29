<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Service\Upload\Stage\ResolveLicenseStage;
use Slink\Media\Domain\Enum\License;
use Slink\User\Domain\ValueObject\UserPreferences;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\MemoryProvider;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

#[Group('sc-1227')]
class ResolveLicenseStageTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @throws Exception
   */
  #[Test]
  public function itLeavesContextUnchangedWhenLicensingDisabled(): void {
    $configProvider = new MemoryProvider(['media.enableLicensing' => false]);

    $stage = new ResolveLicenseStage($configProvider);

    $file = $this->createStub(File::class);
    $context = $this
      ->contextWithFile($file)
      ->withPreferences(UserPreferences::fromPayload(['license.default' => 'cc-by']));

    $result = $stage->process($context);

    $this->assertNull($result->license());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itAppliesPreferenceLicenseWhenLicensingEnabled(): void {
    $configProvider = new MemoryProvider(['media.enableLicensing' => true]);

    $stage = new ResolveLicenseStage($configProvider);

    $file = $this->createStub(File::class);
    $context = $this
      ->contextWithFile($file)
      ->withPreferences(UserPreferences::fromPayload(['license.default' => 'cc-by']));

    $result = $stage->process($context);

    $this->assertSame(License::CC_BY, $result->license());
  }
}
