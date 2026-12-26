<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\BootStepInterface;
use Symfony\Component\Dotenv\Dotenv;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\AccessSeams;

#[Group('sc-1227')]
final class DeprecatedEnvBootTest extends HttpTestCase {
  use AccessSeams;
  use RunsBootCommand;

  private const array RENAMED = [
    'IMAGE_MAX_SIZE' => 'MEDIA_MAX_SIZE',
    'IMAGE_CHUNK_SIZE' => 'MEDIA_CHUNK_SIZE',
    'IMAGE_ALLOWED_FORMATS' => 'MEDIA_ALLOWED_FORMATS',
    'IMAGE_ALLOW_ONLY_PUBLIC_IMAGES' => 'MEDIA_ALLOW_ONLY_PUBLIC_MEDIA',
    'IMAGE_ENABLE_DEDUPLICATION' => 'MEDIA_ENABLE_DEDUPLICATION',
    'IMAGE_ENABLE_LICENSING' => 'MEDIA_ENABLE_LICENSING',
    'IMAGE_ALLOW_GUEST_UPLOADS' => 'MEDIA_ALLOW_GUEST_UPLOADS',
  ];

  private const array DEFAULTS = [
    'media.maxSize' => '15M',
    'media.chunkSize' => '2M',
    'media.allowedFormats' => -1,
    'media.allowOnlyPublicMedia' => false,
    'media.enableDeduplication' => true,
    'media.enableLicensing' => false,
    'access.allowGuestUploads' => false,
  ];

  /** @var array<string, string|false> */
  private array $process = [];

  protected function setUp(): void {
    parent::setUp();

    foreach ([...\array_keys(self::RENAMED), ...\array_values(self::RENAMED)] as $name) {
      $this->process[$name] = \getenv($name);
    }
  }

  protected function tearDown(): void {
    foreach ($this->process as $name => $value) {
      if ($value === false) {
        \putenv($name);

        continue;
      }

      \putenv($name . '=' . $value);
    }

    parent::tearDown();
  }

  #[Test]
  #[TestWith(['IMAGE_MAX_SIZE', '20M', 'media.maxSize', '20M'])]
  #[TestWith(['IMAGE_CHUNK_SIZE', '4M', 'media.chunkSize', '4M'])]
  #[TestWith(['IMAGE_ALLOWED_FORMATS', '3', 'media.allowedFormats', 3])]
  #[TestWith(['IMAGE_ALLOW_ONLY_PUBLIC_IMAGES', 'true', 'media.allowOnlyPublicMedia', true])]
  #[TestWith(['IMAGE_ENABLE_DEDUPLICATION', 'false', 'media.enableDeduplication', false])]
  #[TestWith(['IMAGE_ENABLE_LICENSING', 'true', 'media.enableLicensing', true])]
  #[TestWith(['IMAGE_ALLOW_GUEST_UPLOADS', 'true', 'access.allowGuestUploads', true])]
  public function anOldNameStillAppliesAndBootNamesItsReplacement(
    string $old,
    string $value,
    string $setting,
    mixed $expected,
  ): void {
    $this->installWith([$old => $value]);

    self::assertSame($expected, $this->effective([$setting])[$setting]);

    $warning = $this->deprecationWarning($this->bootReport());

    self::assertSame(1, \substr_count($warning, $old), $warning);
    self::assertStringContainsString(self::RENAMED[$old], $warning);
  }

  #[Test]
  public function everyOldNameSetIsWarnedOnce(): void {
    $this->installWith([
      'IMAGE_MAX_SIZE' => '20M',
      'IMAGE_CHUNK_SIZE' => '4M',
      'IMAGE_ALLOWED_FORMATS' => '3',
      'IMAGE_ALLOW_ONLY_PUBLIC_IMAGES' => 'true',
      'IMAGE_ENABLE_DEDUPLICATION' => 'false',
      'IMAGE_ENABLE_LICENSING' => 'true',
      'IMAGE_ALLOW_GUEST_UPLOADS' => 'true',
    ]);

    $warning = $this->deprecationWarning($this->bootReport());

    foreach (self::RENAMED as $old => $new) {
      self::assertSame(1, \substr_count($warning, $old), $warning);
      self::assertStringContainsString($new, $warning);
    }
  }

  #[Test]
  public function theNewNameWinsOverTheOldOne(): void {
    $this->installWith(['IMAGE_MAX_SIZE' => '20M', 'MEDIA_MAX_SIZE' => '30M']);

    self::assertSame('30M', $this->effective(['media.maxSize'])['media.maxSize']);
    self::assertStringContainsString('IMAGE_MAX_SIZE', $this->deprecationWarning($this->bootReport()));
  }

  #[Test]
  public function theNewNameAloneAppliesWithoutAWarning(): void {
    $this->installWith(['MEDIA_MAX_SIZE' => '30M']);

    self::assertSame('30M', $this->effective(['media.maxSize'])['media.maxSize']);
    $this->assertNoDeprecationWarning($this->bootReport());
  }

  #[Test]
  public function withNeitherNameTheDefaultsApplyAndBootStaysQuiet(): void {
    $this->installWith([]);

    self::assertSame(self::DEFAULTS, $this->effective(\array_keys(self::DEFAULTS)));
    $this->assertNoDeprecationWarning($this->bootReport());
  }

  /**
   * @param array<string, string> $variables
   */
  private function installWith(array $variables): void {
    unset($_ENV['SYMFONY_DOTENV_VARS'], $_SERVER['SYMFONY_DOTENV_VARS']);

    foreach (\array_keys($this->process) as $name) {
      unset($_ENV[$name], $_SERVER[$name]);
      \putenv($name);
    }

    foreach ($variables as $name => $value) {
      $_ENV[$name] = $value;
      $_SERVER[$name] = $value;
      \putenv($name . '=' . $value);
    }

    $project = \dirname(__DIR__, 4);
    $shipped = \is_file($project . '/.env.example') ? $project . '/.env.example' : $project . '/.env';
    $values = new Dotenv()->parse((string) \file_get_contents($shipped));

    new Dotenv()->populate(\array_filter(
      $values,
      static fn (string $name): bool => \str_starts_with($name, 'MEDIA_'),
      ARRAY_FILTER_USE_KEY,
    ));

    $this->useEnv([]);
  }

  /**
   * @param list<string> $settings
   * @return array<string, mixed>
   */
  private function effective(array $settings): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/settings/global', $this->bootAdmin()));
    $payload = $this->responsePayload();
    $effective = [];

    foreach ($settings as $setting) {
      [$category, $name] = \explode('.', $setting);
      $values = $payload[$category] ?? null;
      self::assertIsArray($values, \sprintf('There is no "%s" settings category.', $category));
      $effective[$setting] = $values[$name] ?? null;
    }

    return $effective;
  }

  /**
   * @return class-string<BootStepInterface>
   */
  private function step(): string {
    $step = self::classIn('Shared', 'DeprecatedEnvStep');
    self::assertTrue(\is_a($step, BootStepInterface::class, true), $step . ' is not a boot step.');

    return $step;
  }

  private function deprecationWarning(RecordingBootReporter $report): string {
    self::assertSame([], $report->details(BootStatus::Fail));
    $result = $report->resultOf($this->step());
    self::assertSame(BootStatus::Warn, $result?->status);

    return (string) $result->detail;
  }

  private function assertNoDeprecationWarning(RecordingBootReporter $report): void {
    self::assertSame([], $report->details(BootStatus::Fail));
    self::assertContains($this->step(), $report->steps());
    self::assertSame([], $report->details(BootStatus::Warn));
  }
}
