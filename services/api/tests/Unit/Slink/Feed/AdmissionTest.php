<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-1716')]
#[Group('sc-1227')]
final class AdmissionTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  #[Test]
  #[TestWith([true, 'Automatic'])]
  #[TestWith([false, 'Manual'])]
  public function exploreAdmitsEveryUploadOnlyWhileOnlyPublicImagesAreAllowed(bool $enabled, string $expected): void {
    self::assertSame(self::admission($expected), $this->admittedBy('ExplorePolicy', $enabled));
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

  private static function admission(string $case): mixed {
    return \constant(self::classIn('Feed', 'Admission') . '::' . $case);
  }

  private function admittedBy(string $policy, bool $enabled): mixed {
    $settings = $this->createStub(ConfigurationProviderInterface::class);
    $settings->method('get')->willReturnMap([['media.allowOnlyPublicMedia', $enabled]]);

    return self::ask(self::assembled(self::classIn('Feed', $policy), $settings));
  }

  private static function ask(mixed $policy): mixed {
    return $policy->admission();
  }
}
