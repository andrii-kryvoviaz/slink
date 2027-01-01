<?php

declare(strict_types=1);

namespace Tests\Support;

use Jcupitt\Vips\FFI;
use Jcupitt\Vips\Image as VipsImage;
use Slink\Media\Domain\Format\Ability;
use Slink\Media\Domain\Format\Alias;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Resizable;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Process\Process;

trait ImageFormatFixtures {
  private const array ANIMATED_FORMATS = ['gif', 'webp'];

  private const int PALETTE_BYTES = 72_000;

  private const array CONVERT_FORMATS = ['ico', 'tga'];

  protected const string TAGGED_COPYRIGHT = 'PlantedCopyright';
  protected const string TAGGED_CREATOR = 'PlantedCreator';
  protected const string TAGGED_LATITUDE = 'exif-ifd3-GPSLatitude';
  protected const array TAGGED_DELAYS = [40, 120, 250];
  protected const int TAGGED_LOOP = 3;
  protected const int TAGGED_ORIENTATION = 6;

  private const string SVG_TEMPLATE =
    '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d">'
    . '<rect width="%1$d" height="%2$d" fill="#123456"/></svg>';

  /**
   * @var array<int, string>
   */
  private array $_registeredTempFiles = [];

  protected function imageBytes(string $format, int $width = 32, int $height = 32): string {
    self::assertKnownFormat($format);

    if ($format === 'svg') {
      return \sprintf(self::SVG_TEMPLATE, $width, $height);
    }

    if (\in_array($format, self::CONVERT_FORMATS, true)) {
      return $this->convertBytes($format, $width, $height);
    }

    return self::canvas($width, $height)->writeToBuffer('.' . self::formatExtension($format));
  }

  protected function animatedImageBytes(string $format, int $frames = 3, int $width = 32, int $height = 32): string {
    return match ($format) {
      'gif', 'webp' => $this->animatedPages($format, $frames, $width, $height),
      'png' => $this->animatedPng($frames, $width, $height),
      'avif' => (string) \file_get_contents(\dirname(__DIR__) . '/fixtures/sequence.avif'),
      default => throw new \InvalidArgumentException(\sprintf('There are no animated bytes for "%s".', $format)),
    };
  }

  protected function imageFrames(string $bytes): int {
    if (\str_starts_with($bytes, "\x89PNG")) {
      return \count(\array_keys(self::pngChunkTypes($bytes), 'fcTL', true));
    }

    if (\str_starts_with($bytes, 'RIFF')) {
      return (int) VipsImage::newFromBuffer($bytes)->get('n-pages');
    }

    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_frames_');
    \file_put_contents($path, $bytes);
    $this->registerTempFile($path);

    $process = new Process(['ffprobe', '-v', 'error', '-count_packets', '-show_entries', 'stream=nb_read_packets', '-of', 'csv=p=0', $path]);

    return \max(\array_map(\intval(...), \explode("\n", \trim($process->mustRun()->getOutput()))));
  }

  private function animatedPng(int $frames, int $width, int $height): string {
    $sequence = 0;
    $png = "\x89PNG\r\n\x1a\n"
      . self::pngPart('IHDR', \pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
      . self::pngPart('sPLT', "slink\0\x08" . \str_repeat("\x01", self::PALETTE_BYTES))
      . self::pngPart('acTL', \pack('NN', $frames, 0));

    for ($i = 0; $i < $frames; $i++) {
      $pixels = (string) \gzcompress(\str_repeat("\0" . \str_repeat(\pack('C', 40 * ($i + 1)), $width * 3), $height));
      $png .= self::pngPart('fcTL', \pack('NNNNNnnCC', $sequence++, $width, $height, 0, 0, 1, 10, 0, 0));

      if ($i === 0) {
        $png .= self::pngPart('IDAT', $pixels);
        continue;
      }

      $png .= self::pngPart('fdAT', \pack('N', $sequence++) . $pixels);
    }

    return $png . self::pngPart('IEND', '');
  }

  private static function pngPart(string $type, string $data): string {
    return \pack('N', \strlen($data)) . $type . $data . \pack('N', \crc32($type . $data));
  }

  private function animatedPages(string $format, int $frames, int $width, int $height): string {

    $pages = [];

    for ($i = 0; $i < $frames; $i++) {
      $pages[] = VipsImage::black($width, $height, ['bands' => 3])->add(40 * ($i + 1))->cast('uchar');
    }

    $joined = VipsImage::arrayjoin($pages, ['across' => 1])->copy();
    $joined->set('page-height', $height);
    $joined->set('n-pages', $frames);
    $joined->set('delay', \array_fill(0, $frames, 100));

    return $joined->writeToBuffer('.' . self::formatExtension($format));
  }

  protected function taggedImageBytes(string $format, bool $animated = false, bool $transparent = false): string {
    $height = 48;
    $pages = $animated ? \count(self::TAGGED_DELAYS) : 1;
    $image = VipsImage::gaussnoise(64, $height * $pages, ['mean' => 128, 'sigma' => 40, 'seed' => 7])
      ->bandjoin([90, 160])
      ->cast('uchar')
      ->copy(['interpretation' => 'srgb'])
      ->icc_transform('srgb');

    if ($transparent) {
      $image = $image->bandjoin($image->extract_band(0)->linear(-1, 255)->cast('uchar'));
    }

    $image->set('exif-ifd0-Copyright', self::TAGGED_COPYRIGHT);
    $image->set('exif-ifd3-GPSLatitudeRef', 'N');
    $image->set(self::TAGGED_LATITUDE, '51/1 30/1 0/1');
    $image->set('orientation', self::TAGGED_ORIENTATION);
    $image->setType(
      FFI::gtypes('VipsBlob'),
      'xmp-data',
      '<x:xmpmeta xmlns:x="adobe:ns:meta/">' . self::TAGGED_CREATOR . '</x:xmpmeta>',
    );

    if ($animated) {
      $image->set('page-height', $height);
      $image->set('n-pages', $pages);
      $image->set('delay', self::TAGGED_DELAYS);
      $image->set('loop', self::TAGGED_LOOP);
    }

    if ($transparent && $format === 'png') {
      return $this->withGamma($image->writeToBuffer('.png', ['palette' => true]));
    }

    if ($format === 'tiff') {
      return $this->withCopyright($image->writeToBuffer('.tiff'));
    }

    return $image->writeToBuffer('.' . self::formatExtension($format));
  }

  /**
   * @return list<string>
   */
  protected function metadataTraces(string $bytes): array {
    $image = VipsImage::newFromBuffer($bytes);
    $traces = [
      'copyright' => $image->getType('exif-ifd0-Copyright') !== 0 || \str_contains($bytes, self::TAGGED_COPYRIGHT),
      'gps' => $image->getType(self::TAGGED_LATITUDE) !== 0,
      'xmp' => $image->getType('xmp-data') !== 0 || \str_contains($bytes, self::TAGGED_CREATOR),
      'text' => \array_intersect(self::pngChunkTypes($bytes), ['tEXt', 'zTXt', 'iTXt']) !== [],
    ];

    return \array_keys(\array_filter($traces));
  }

  /**
   * @return list<string>
   */
  private static function pngChunkTypes(string $bytes): array {
    if (!\str_starts_with($bytes, "\x89PNG")) {
      return [];
    }

    $types = [];
    for ($offset = 8; $offset + 8 <= \strlen($bytes); $offset += 12 + (int) \hexdec(\bin2hex(\substr($bytes, $offset, 4)))) {
      $types[] = \substr($bytes, $offset + 4, 4);
    }

    return $types;
  }

  private function withGamma(string $png): string {
    $header = 33;
    $chunk = 'gAMA' . \pack('N', 45455);

    return \substr($png, 0, $header) . \pack('N', 4) . $chunk . \pack('N', \crc32($chunk)) . \substr($png, $header);
  }

  private function withCopyright(string $tiff): string {
    $directory = \hexdec(\bin2hex(\strrev(\substr($tiff, 4, 4))));
    $count = \hexdec(\bin2hex(\strrev(\substr($tiff, (int) $directory, 2))));
    $text = self::TAGGED_COPYRIGHT . "\x00\x00";
    $entries = \str_split(\substr($tiff, (int) $directory + 2, (int) $count * 12), 12);
    $entries[] = \pack('vvVV', 33432, 2, \strlen($text) - 1, \strlen($tiff));
    \usort($entries, static fn (string $a, string $b): int => \strrev(\substr($a, 0, 2)) <=> \strrev(\substr($b, 0, 2)));

    return \substr_replace($tiff, \pack('V', \strlen($tiff) + \strlen($text)), 4, 4)
      . $text
      . \pack('v', \count($entries))
      . \implode('', $entries)
      . \pack('V', 0);
  }

  protected function uploadedImage(string $format, ?string $bytes = null): UploadedFile {
    self::assertKnownFormat($format);

    $payload = $bytes ?? $this->imageBytes($format);
    $extension = self::formatExtension($format);
    $temp = \tempnam(\sys_get_temp_dir(), 'slink_format_fixture_') . '.' . $extension;

    \file_put_contents($temp, $payload);
    $this->registerTempFile($temp);

    return new UploadedFile($temp, 'fixture.' . $extension, self::formatMimeType($format), null, true);
  }

  public static function formatExtension(string $format): string {
    self::assertKnownFormat($format);

    return Alias::names(ImageFormat::from($format))[0];
  }

  public static function formatMimeType(string $format): string {
    self::assertKnownFormat($format);

    return ImageFormat::from($format)->mimeTypes()[0];
  }

  /**
   * @return array<int, string>
   */
  public static function allFormatKeys(): array {
    return \array_column(ImageFormat::cases(), 'value');
  }

  /**
   * @return array<int, string>
   */
  public static function resizableFormatKeys(): array {
    return self::formatKeys(Resizable::class);
  }

  /**
   * @param class-string<Ability> ...$abilities
   * @return list<string>
   */
  protected static function formatKeys(string ...$abilities): array {
    return \array_column(
      \array_filter(
        ImageFormat::cases(),
        static fn (ImageFormat $format): bool => \array_all($abilities, static fn (string $ability): bool => $format->is($ability)),
      ),
      'value',
    );
  }

  public static function formatLoader(string $format): string {
    return match (ImageFormat::from($format)) {
      ImageFormat::PNG => 'pngload_buffer',
      ImageFormat::JPEG => 'jpegload_buffer',
      ImageFormat::GIF => 'gifload_buffer',
      ImageFormat::WebP => 'webpload_buffer',
      ImageFormat::AVIF, ImageFormat::HEIC => 'heifload_buffer',
      ImageFormat::SVG => 'svgload_buffer',
      ImageFormat::BMP, ImageFormat::ICO, ImageFormat::TGA => 'magickload_buffer',
      ImageFormat::TIFF => 'tiffload_buffer',
    };
  }

  /**
   * @return array<int, string>
   */
  public static function animatedFormatKeys(): array {
    return self::ANIMATED_FORMATS;
  }

  private static function canvas(int $width, int $height): VipsImage {
    return VipsImage::black($width, $height, ['bands' => 3])->add(120)->cast('uchar');
  }

  private function convertBytes(string $format, int $width, int $height): string {
    if (!self::convertAvailable()) {
      throw new \RuntimeException('ImageMagick "convert" is required to generate ' . $format . ' fixtures.');
    }

    $source = \tempnam(\sys_get_temp_dir(), 'slink_format_src_') . '.png';
    $target = \tempnam(\sys_get_temp_dir(), 'slink_format_dst_') . '.' . self::formatExtension($format);

    self::canvas($width, $height)->writeToFile($source);

    [$exitCode, $stderr] = self::runProcess(['convert', $source, $target]);

    if ($exitCode !== 0 || !\is_file($target)) {
      @\unlink($source);
      @\unlink($target);

      throw new \RuntimeException(\sprintf('Failed to generate %s fixture via convert: %s', $format, $stderr));
    }

    $bytes = (string) \file_get_contents($target);

    @\unlink($source);
    @\unlink($target);

    return $bytes;
  }

  private static function convertAvailable(): bool {
    [$exitCode] = self::runProcess(['convert', '-version']);

    return $exitCode === 0;
  }

  /**
   * @param list<string> $command
   * @return array{0: int, 1: string}
   */
  private static function runProcess(array $command): array {
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = \proc_open($command, $descriptors, $pipes);

    if (!\is_resource($process)) {
      return [-1, 'Unable to start process.'];
    }

    \stream_get_contents($pipes[1]);
    $stderr = (string) \stream_get_contents($pipes[2]);

    foreach ($pipes as $pipe) {
      \fclose($pipe);
    }

    return [\proc_close($process), $stderr];
  }

  private function registerTempFile(string $path): void {
    $this->_registeredTempFiles[] = $path;

    \register_shutdown_function(static function () use ($path): void {
      if (\is_file($path)) {
        @\unlink($path);
      }
    });
  }

  private static function assertKnownFormat(string $format): void {
    if (ImageFormat::tryFrom($format) === null) {
      throw new \InvalidArgumentException(\sprintf('Unknown image format key "%s".', $format));
    }
  }
}
