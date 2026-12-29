<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Domain\Enum\Admission;
use Slink\Feed\Domain\Policy\ExplorePolicy;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;

#[Group('sc-1716')]
#[Group('sc-1227')]
final class AdmissionTest extends TestCase {
  #[Test]
  #[TestWith([true, Admission::Automatic])]
  #[TestWith([false, Admission::Manual])]
  public function exploreAdmitsEveryUploadOnlyWhileOnlyPublicImagesAreAllowed(bool $enabled, Admission $expected): void {
    self::assertSame($expected, $this->admittedBy($enabled));
  }

  #[Test]
  public function theExplorePolicyIsTheOnlyReaderOfTheSettingOutsideTheSettingsModule(): void {
    self::assertSame(['ExplorePolicy.php'], self::sourcesNaming('allowOnlyPublicMedia'));
    self::assertSame([], self::sourcesNaming('allowOnlyPublicImages'));
  }

  /**
   * @return list<string>
   */
  private static function sourcesNaming(string $setting): array {
    $root = \dirname(__DIR__, 4) . '/src';
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
    $readers = [];

    /** @var \SplFileInfo $file */
    foreach ($files as $file) {
      if (\str_starts_with($file->getPathname(), $root . '/Slink/Settings/')) {
        continue;
      }

      if (\str_contains($file->getPathname(), '/DataMigrations/')) {
        continue;
      }

      if (\str_contains((string) \file_get_contents($file->getPathname()), $setting)) {
        $readers[] = $file->getFilename();
      }
    }

    return $readers;
  }

  private function admittedBy(bool $enabled): Admission {
    $settings = $this->createStub(ConfigurationProviderInterface::class);
    $settings->method('get')->willReturnMap([['media.allowOnlyPublicMedia', $enabled]]);

    return new ExplorePolicy($settings)->admission();
  }
}
