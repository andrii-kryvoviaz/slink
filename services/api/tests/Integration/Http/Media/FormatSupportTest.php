<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\Format\Alias;
use Slink\Media\Domain\Format\Convertible;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\Media;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Video\Infrastructure\Ffmpeg\Container;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Process\Process;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Video\PostsVideos;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1022')]
final class FormatSupportTest extends HttpTestCase {
  use ImageFormatFixtures;
  use PostsVideos;

  /**
   * @return iterable<string, array{class-string<Format>}>
   */
  public static function families(): iterable {
    $files = \glob(\dirname(__DIR__, 4) . '/src/Slink/Media/Domain/Format/*.php') ?: [];

    foreach ($files as $file) {
      $name = \pathinfo($file, PATHINFO_FILENAME);
      $class = 'Slink\\Media\\Domain\\Format\\' . $name;

      if (\enum_exists($class) && \is_a($class, Format::class, true)) {
        yield $name => [$class];
      }
    }
  }

  /**
   * @param class-string<Format> $family
   */
  #[Test]
  #[DataProvider('families')]
  public function theTypeOfEveryFormatHasAnAnalyzerAndAResourceAdapter(string $family): void {
    $formats = static::getContainer()->get(KnownFormats::class);
    $adapters = static::getContainer()->get(ResourceAdapterLocator::class);
    self::assertInstanceOf(KnownFormats::class, $formats);
    self::assertInstanceOf(ResourceAdapterLocator::class, $adapters);

    self::assertContains($family, $formats->families());

    foreach ($family::cases() as $format) {
      self::assertSame(Media::class, $adapters->get($format->type())->resourceClass());
    }
  }

  /**
   * @return iterable<string, array{Format}>
   */
  public static function formats(): iterable {
    foreach (self::families() as [$family]) {
      foreach ($family::cases() as $format) {
        yield $format->label() => [$format];
      }
    }
  }

  #[Test]
  #[DataProvider('formats')]
  public function everyFormatIsStoredInItsOwnFormatWithItsSizeWhenMetadataIsRemoved(Format $format): void {
    $token = $this->actor('owner');
    $this->saveSettings('image', ['stripExifMetadata' => true, 'compressionQuality' => 80]);

    self::assertSame(201, $this->postVideo($this->fixture($format), $token), $this->answer());
    $id = $this->extractId($this->answer());
    $this->connection();
    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $token), $this->answer());

    /** @var array{type: string, media: array{fileName: string, mimeType: string, width: int, height: int}} $resource */
    $resource = $this->responsePayload();
    $media = $resource['media'];
    $expected = $this->storedAs($format);
    $bytes = (string) $this->stores()->media()->read(Key::parse($media['fileName']));

    self::assertSame($expected->type()->value, $resource['type']);
    self::assertContains($media['mimeType'], $expected->mimeTypes());
    self::assertContains(new \finfo(FILEINFO_MIME_TYPE)->buffer($bytes), $expected->mimeTypes(), 'The stored file has another format.');
    self::assertSame($expected->mimeTypes()[0], $media['mimeType']);
    self::assertContains(\pathinfo($media['fileName'], PATHINFO_EXTENSION), Alias::names($expected));
    self::assertSame($this->dimensions($format), [$media['width'], $media['height']]);

    if ($expected instanceof VideoFormat) {
      self::assertContains(Container::of($expected)->demuxer, $this->demuxers($bytes));
    }
  }

  private function fixture(Format $format): UploadedFile {
    return match ($format::class) {
      ImageFormat::class => $this->uploadedImage((string) $format->value, $this->imageBytes((string) $format->value, 48, 32)),
      VideoFormat::class => $this->video('clip.' . $format->value),
      default => self::fail('No fixture exists for ' . $format::class),
    };
  }

  /**
   * @return array{int, int}
   */
  private function dimensions(Format $format): array {
    return match ($format) {
      VideoFormat::MP4 => [320, 180],
      VideoFormat::WebM => [240, 136],
      VideoFormat::MOV => [160, 120],
      VideoFormat::MKV => [208, 160],
      default => [48, 32],
    };
  }

  private function storedAs(Format $format): Format {
    if ($format->is(Convertible::class)) {
      return ImageFormat::JPEG;
    }

    return $format;
  }

  /**
   * @return list<string>
   */
  private function demuxers(string $bytes): array {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_container_');
    \file_put_contents($path, $bytes);
    $this->registerTempFile($path);
    $process = new Process(['ffprobe', '-v', 'error', '-show_entries', 'format=format_name', '-of', 'default=nw=1:nk=1', $path]);

    return \explode(',', \trim($process->mustRun()->getOutput()));
  }
}
