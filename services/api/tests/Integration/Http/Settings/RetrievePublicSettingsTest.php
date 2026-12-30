<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Settings;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Repository\SettingsRepositoryInterface;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1227')]
final class RetrievePublicSettingsTest extends HttpTestCase {
  #[Test]
  public function itExposesAllowedFormatLabelsForRestrictedFormats(): void {
    $this->seedAllowedFormats('png,jpeg');

    $media = $this->requestPublicSettings('media');

    self::assertSame(['PNG', 'JPEG', 'MP4', 'WebM', 'MOV', 'MKV'], $media['allowedFormatLabels'] ?? null);
    self::assertSame(
      ['image/png', 'image/jpeg', 'image/jpg', 'video/mp4', 'video/x-m4v', 'video/webm', 'video/quicktime', 'video/x-matroska', 'video/matroska'],
      $media['allowedMimeTypes'] ?? null,
    );
  }

  #[Test]
  public function itExposesAllFormatLabelsByDefaultWithoutLeakingTheSetting(): void {
    $media = $this->requestPublicSettings('media');

    $expectedLabels = array_map(
      static fn (Format $format): string => $format->label(),
      [...ImageFormat::cases(), ...VideoFormat::cases()],
    );

    self::assertSame($expectedLabels, $media['allowedFormatLabels'] ?? null);
    self::assertArrayNotHasKey('allowedFormats', $media);
    self::assertMatchesRegularExpression('/^\d+[kM]$/', $media['maxSize'] ?? '');
  }

  #[Test]
  public function itDescribesEveryKnownFormatAllowedOrNot(): void {
    $this->seedAllowedFormats('png');

    /** @var list<array{value: string, target: array<string, mixed>|null}> $formats */
    $formats = $this->requestPublicSettings('media')['formats'] ?? [];
    $described = \array_column($formats, null, 'value');

    self::assertSame(\array_column([...ImageFormat::cases(), ...VideoFormat::cases()], 'value'), \array_keys($described));
    self::assertSame(
      [
        'value' => 'jpeg',
        'label' => 'JPEG',
        'type' => 'image',
        'extensions' => ['jpg', 'jpeg'],
        'mimeTypes' => ['image/jpeg', 'image/jpg'],
        'target' => ['label' => 'JPG', 'lossy' => true, 'animated' => false],
      ],
      $described['jpeg'],
    );
    self::assertSame(
      ['value' => 'mov', 'label' => 'MOV', 'type' => 'video', 'extensions' => ['mov'], 'mimeTypes' => ['video/quicktime'], 'target' => null],
      $described['mov'],
    );
    self::assertSame(
      ['value' => 'mp4', 'label' => 'MP4', 'type' => 'video', 'extensions' => ['m4v', 'mp4'], 'mimeTypes' => ['video/mp4', 'video/x-m4v'], 'target' => null],
      $described['mp4'],
    );
    self::assertSame(
      ['value' => 'mkv', 'label' => 'MKV', 'type' => 'video', 'extensions' => ['mkv'], 'mimeTypes' => ['video/x-matroska', 'video/matroska'], 'target' => null],
      $described['mkv'],
    );
    self::assertSame(
      [
        'png' => ['label' => 'PNG', 'lossy' => false, 'animated' => false],
        'jpeg' => ['label' => 'JPG', 'lossy' => true, 'animated' => false],
        'webp' => ['label' => 'WebP', 'lossy' => true, 'animated' => true],
        'avif' => ['label' => 'AVIF', 'lossy' => true, 'animated' => false],
      ],
      \array_filter(\array_column($formats, 'target', 'value')),
    );
  }

  #[Test]
  public function itServesTheUploadRulesInTheMediaBlockAndNoneInTheImageBlock(): void {
    $media = $this->requestPublicSettings('media');
    $image = $this->requestPublicSettings('image');

    foreach (['maxSize', 'chunkSize', 'allowedMimeTypes', 'allowedFormatLabels', 'enableLicensing', 'allowOnlyPublicMedia'] as $key) {
      self::assertArrayHasKey($key, $media);
      self::assertArrayNotHasKey($key, $image);
    }

    self::assertArrayNotHasKey('allowOnlyPublicImages', $image);
    self::assertArrayNotHasKey('allowOnlyPublicImages', $media);
  }

  #[Test]
  public function itDoesNotReadTheSettingsForEveryFormat(): void {
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    $this->requestPublicSettings('media');

    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];
    $reads = \array_filter($queries, static fn (array $query): bool => \str_contains($query['sql'], 'FROM "settings"'));

    self::assertNotSame([], $reads);
    self::assertLessThan(\count(ImageFormat::cases()), \count($reads));
  }

  /**
   * @return array<string, mixed>
   */
  private function requestPublicSettings(string $section): array {
    $this->client->request('GET', '/api/settings/public');

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

    /** @var array<string, array<string, mixed>> $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    $settings = $payload['data'][$section] ?? $payload[$section] ?? null;
    self::assertIsArray($settings);

    return $settings;
  }

  private function seedAllowedFormats(string $formats): void {
    /** @var SettingsRepositoryInterface $repository */
    $repository = static::getContainer()->get(SettingsRepositoryInterface::class);

    $repository->setBulk([
      'media.allowedFormats' => $formats,
    ], SettingCategory::from('media'));

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->flush();
  }
}
