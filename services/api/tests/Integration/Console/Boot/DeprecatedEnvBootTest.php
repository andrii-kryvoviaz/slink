<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\Step\DeprecatedEnvStep;
use Symfony\Component\Dotenv\Dotenv;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1227')]
final class DeprecatedEnvBootTest extends HttpTestCase {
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
    'media.allowedFormats' => 'all',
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
  #[TestWith(['IMAGE_ALLOWED_FORMATS', '3', 'media.allowedFormats', 'png,jpeg'])]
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
  #[TestWith(['all', 'all'])]
  #[TestWith(['-1', 'all'])]
  #[TestWith(['PNG, webp,', 'png,webp'])]
  #[TestWith(['Jpg,jpeg,png', 'png,jpeg'])]
  #[TestWith(['9', 'png,webp'])]
  #[TestWith(['2047', 'png,jpeg,gif,webp,avif,svg,bmp,ico,tga,heic,tiff'])]
  public function theAllowedFormatsAreAnsweredByName(string $value, string $expected): void {
    $this->installWith(['MEDIA_ALLOWED_FORMATS' => $value]);

    $token = $this->bootAdmin();

    foreach (['/api/settings/global', '/api/settings?provider=default'] as $path) {
      self::assertSame(200, $this->apiRequest('GET', $path, $token));
      self::assertSame($expected, $this->responsePayload()['media']['allowedFormats'] ?? null, $path);
    }
  }

  #[Test]
  #[TestWith(['png,jpge', 'Unknown format "jpge"', false])]
  #[TestWith(['png,jpge', 'Unknown format "jpge"', true])]
  #[TestWith(['', 'At least one allowed format is required', false])]
  #[TestWith(['0', 'At least one allowed format is required', false])]
  #[TestWith(['2048', 'At least one allowed format is required', true])]
  public function allowedFormatsThatMakeNoSenseFailLoudly(string $value, string $reason, bool $stored): void {
    if ($stored) {
      $this->saveSettings('media', ['maxSize' => '5M', 'allowedFormats' => 'png']);
    }

    $this->installWith(['MEDIA_ALLOWED_FORMATS' => $value]);
    $message = \sprintf('Invalid environment variable "MEDIA_ALLOWED_FORMATS": %s', $reason);

    self::assertSame([$message], $this->bootReport()->details(BootStatus::Fail));
    self::assertSame(500, $this->apiRequest('GET', '/api/settings/public'));
    self::assertSame($message, $this->responsePayload()['error']['message'] ?? null);
  }

  #[Test]
  #[TestWith(['1G', '1024M', '20m', '20M'])]
  #[TestWith(['20m', '20M', '20m', '20M'])]
  #[TestWith(['20971520', '20M', '20971520', '20M'])]
  #[TestWith(['1536K', '1536k', '1536K', '1536k'])]
  public function theSizesAreAnsweredInTheSpellingOfTheSettings(string $maxSize, string $expectedMaxSize, string $chunkSize, string $expectedChunkSize): void {
    $this->installWith(['MEDIA_MAX_SIZE' => $maxSize, 'MEDIA_CHUNK_SIZE' => $chunkSize]);

    self::assertSame(
      ['media.maxSize' => $expectedMaxSize, 'media.chunkSize' => $expectedChunkSize],
      $this->effective(['media.maxSize', 'media.chunkSize']),
    );
  }

  #[Test]
  #[TestWith(['MEDIA_MAX_SIZE', '20 MB'])]
  #[TestWith(['MEDIA_CHUNK_SIZE', ''])]
  public function sizesThatMakeNoSenseFailLoudly(string $name, string $value): void {
    $this->installWith([$name => $value]);
    $message = \sprintf('Invalid environment variable "%s": Invalid size: "%s" is not a number with an optional unit k, M or G', $name, $value);

    self::assertSame([$message], $this->bootReport()->details(BootStatus::Fail));
    self::assertSame(500, $this->apiRequest('GET', '/api/settings/public'));
    self::assertSame($message, $this->responsePayload()['error']['message'] ?? null);
  }

  #[Test]
  #[TestWith(['MEDIA_MAX_SIZE', '0', 'Max size must be greater than 0'])]
  #[TestWith(['MEDIA_MAX_SIZE', '11G', 'Max size cannot be greater than 10G'])]
  #[TestWith(['MEDIA_CHUNK_SIZE', '0', 'Chunk size cannot be smaller than 1M'])]
  #[TestWith(['MEDIA_CHUNK_SIZE', '1G', 'Chunk size cannot be greater than 25M'])]
  public function sizesOutsideTheLimitsFailLoudly(string $name, string $value, string $reason): void {
    $this->installWith([$name => $value]);

    self::assertSame(
      [\sprintf('Invalid environment variable "%s": %s', $name, $reason)],
      $this->bootReport()->details(BootStatus::Fail),
    );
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

  private function deprecationWarning(RecordingBootReporter $report): string {
    self::assertSame([], $report->details(BootStatus::Fail));
    $result = $report->resultOf(DeprecatedEnvStep::class);
    self::assertSame(BootStatus::Warn, $result?->status);

    return (string) $result->detail;
  }

  private function assertNoDeprecationWarning(RecordingBootReporter $report): void {
    self::assertSame([], $report->details(BootStatus::Fail));
    self::assertContains(DeprecatedEnvStep::class, $report->steps());
    self::assertSame([], $report->details(BootStatus::Warn));
  }
}
