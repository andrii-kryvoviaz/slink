<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Media\Domain\Format\Animatable;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Strippable;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Image\Domain\Service\ImageFileTransformerInterface;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

final class FormatRoundTripTest extends HttpTestCase {
  use ImageFormatFixtures;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  /**
   * @return array<int, array{0: string}>
   */
  public static function allFormatProvider(): array {
    return \array_map(static fn(string $format): array => [$format], self::allFormatKeys());
  }

  /**
   * @return array<int, array{0: string}>
   */
  public static function resizableFormatProvider(): array {
    return \array_map(static fn(string $format): array => [$format], self::resizableFormatKeys());
  }

  /**
   * @return array<int, array{0: string}>
   */
  public static function animatedFormatProvider(): array {
    return \array_map(static fn(string $format): array => [$format], self::animatedFormatKeys());
  }

  /**
   * @return array<int, array{0: string, 1: string}>
   */
  public static function animatedConversionProvider(): array {
    return [['gif', 'webp'], ['webp', 'gif']];
  }

  /**
   * @return array<int, array{0: string}>
   */
  public static function forcedConversionProvider(): array {
    return [['heic'], ['tiff'], ['tga']];
  }

  /**
   * @return array<int, array{0: string}>
   */
  public static function preservedFormatProvider(): array {
    return [['jpeg'], ['png'], ['gif'], ['webp'], ['avif'], ['bmp'], ['svg']];
  }

  /**
   * @return array<int, array{0: string}>
   */
  public static function passThroughFormatProvider(): array {
    return [['svg'], ['ico']];
  }

  private function bootActors(): void {
    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  private function signature(): UrlSignatureInterface {
    /** @var UrlSignatureInterface $signature */
    $signature = static::getContainer()->get(UrlSignatureInterface::class);

    return $signature;
  }

  /**
   * @return array{0: int, 1: UploadedFile, 2: string}
   */
  private function tryUpload(string $token, string $format, bool $isPublic, ?string $bytes = null): array {
    try {
      $bytes = $bytes ?? $this->imageBytes($format);
      $file = $this->uploadedImage($format, $bytes);
    } catch (\RuntimeException $exception) {
      self::markTestSkipped(\sprintf('Cannot build %s fixture: %s', $format, $exception->getMessage()));
    }

    $parameters = $isPublic ? ['isPublic' => 'true'] : [];

    $this->client->request(
      'POST',
      '/api/media',
      $parameters,
      ['image' => $file],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token],
    );

    return [$this->client->getResponse()->getStatusCode(), $file, $bytes];
  }

  private function uploadOrSkip(string $token, string $format, bool $isPublic, ?string $bytes = null): string {
    [$status] = $this->tryUpload($token, $format, $isPublic, $bytes);

    self::assertSame(
      Response::HTTP_CREATED,
      $status,
      \sprintf('Upload of %s failed: %s', $format, (string) $this->client->getResponse()->getContent()),
    );

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  /**
   * @return array<string, mixed>
   */
  private function imageDetail(string $token, string $imageId): array {
    $status = $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $token);
    self::assertSame(
      200,
      $status,
      'Detail request failed: ' . (string) $this->client->getResponse()->getContent(),
    );

    /** @var array{data?: array<string, mixed>} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'] ?? $payload;
  }

  private function publishedResizeShare(string $imageId, int $width): string {
    $signature = $this->signature()->sign($imageId, ['width' => $width]);
    $shareId = $this->createImageShareWithWidth($this->ownerToken, $imageId, $width);
    $this->publishShare($this->ownerToken, $shareId);

    return $signature;
  }

  private function createImageShareWithWidth(string $token, string $imageId, int $width): string {
    $this->apiRequest('POST', \sprintf('/api/media/%s/shares?width=%d', $imageId, $width), $token);

    $response = $this->client->getResponse();
    self::assertContains(
      $response->getStatusCode(),
      [200, 201],
      'Create share failed: ' . (string) $response->getContent(),
    );

    return $this->extractId((string) $response->getContent());
  }

  private function createImageShareWithWidthAndFormat(string $token, string $imageId, int $width, string $format): string {
    $this->apiRequest('POST', \sprintf('/api/media/%s/shares?width=%d&format=%s', $imageId, $width, $format), $token);

    $response = $this->client->getResponse();
    self::assertContains(
      $response->getStatusCode(),
      [200, 201],
      'Create cross-format share failed: ' . (string) $response->getContent(),
    );

    return $this->extractId((string) $response->getContent());
  }

  /**
   * @return array{0: int, 1: string, 2: string}
   */
  private function fetchTransformedAsNonOwner(string $imageId, string $extension, int $width, string $signature): array {
    $path = \sprintf('/api/image/%s.%s?width=%d&s=%s', $imageId, $extension, $width, $signature);

    $this->client->request('GET', $path, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->nonOwnerToken]);

    $response = $this->client->getResponse();

    return [
      $response->getStatusCode(),
      (string) $response->headers->get('Content-Type'),
      $this->client->getInternalResponse()->getContent(),
    ];
  }

  /**
   * @return array{0: int, 1: string, 2: string}
   */
  private function fetchAsOwner(string $path): array {
    $this->client->request('GET', $path, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken]);

    $response = $this->client->getResponse();

    return [
      $response->getStatusCode(),
      (string) $response->headers->get('Content-Type'),
      $this->client->getInternalResponse()->getContent(),
    ];
  }

  private function decode(string $bytes): VipsImage {
    self::assertNotSame('', $bytes, 'Served image body is empty.');

    return VipsImage::newFromBuffer($bytes);
  }

  #[Test]
  #[DataProvider('allFormatProvider')]
  public function itUploadsEverySupportedFormat(string $format): void {
    $this->ownerToken = $this->actor('owner');

    [$status] = $this->tryUpload($this->ownerToken, $format, false);

    self::assertSame(
      Response::HTTP_CREATED,
      $status,
      \sprintf('Upload of %s failed: %s', $format, (string) $this->client->getResponse()->getContent()),
    );

    $imageId = $this->extractId((string) $this->client->getResponse()->getContent());
    self::assertNotSame('', $imageId, \sprintf('No id returned for %s upload.', $format));
  }

  #[Test]
  #[DataProvider('forcedConversionProvider')]
  public function itForcesHeicAndTiffToJpegOnUpload(string $format): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false);
    $detail = $this->imageDetail($this->ownerToken, $imageId);

    self::assertSame('image/jpeg', $detail['media']['mimeType'] ?? null, \sprintf('%s was not converted to jpeg.', $format));
    self::assertIsString($detail['media']['fileName'] ?? null);
    self::assertStringEndsWith('.jpg', (string) $detail['media']['fileName']);

    $this->client->request('GET', \sprintf('/api/image/%s.jpg', $imageId), [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken]);
    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

    $served = $this->decode($this->client->getInternalResponse()->getContent());
    self::assertSame('jpegload_buffer', $served->get('vips-loader'), \sprintf('Served %s bytes are not jpeg.', $format));
  }

  #[Test]
  #[DataProvider('preservedFormatProvider')]
  public function itStoresOtherFormatsWithoutForcedConversion(string $format): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false);
    $detail = $this->imageDetail($this->ownerToken, $imageId);

    self::assertSame(
      self::formatMimeType($format),
      $detail['media']['mimeType'] ?? null,
      \sprintf('%s was stored with an unexpected mime type.', $format),
    );
  }

  #[Test]
  #[DataProvider('resizableFormatProvider')]
  public function itServesResizableFormatsThroughPublishedShareWithResize(string $format): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();

    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false);
    $extension = self::formatExtension($format);
    $signature = $this->publishedResizeShare($imageId, 16);

    [$status, $contentType, $body] = $this->fetchTransformedAsNonOwner($imageId, $extension, 16, $signature);

    self::assertSame(200, $status, \sprintf('Non-owner could not read shared %s: %s', $format, $body));

    $decoded = $this->decode($body);
    self::assertLessThanOrEqual(17, $decoded->width, \sprintf('Resize not applied for %s.', $format));
    self::assertGreaterThan(0, $decoded->width);

    self::assertSame(
      self::formatMimeType($format),
      $contentType,
      \sprintf('Content type mismatch for %s.', $format),
    );
    self::assertSame(self::formatLoader($format), $decoded->get('vips-loader'), \sprintf('Served %s bytes have another codec.', $format));
    self::assertContains(new \finfo(FILEINFO_MIME_TYPE)->buffer($body), ImageFormat::from($format)->mimeTypes(), \sprintf('Served bytes are not %s.', $format));
  }

  #[Test]
  #[DataProvider('animatedFormatProvider')]
  public function itPreservesAnimationThroughShareResize(string $format): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();

    $bytes = $this->animatedImageBytes($format, 3);
    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false, $bytes);
    $extension = self::formatExtension($format);
    $signature = $this->publishedResizeShare($imageId, 16);

    [$status, $contentType, $body] = $this->fetchTransformedAsNonOwner($imageId, $extension, 16, $signature);

    self::assertSame(200, $status, \sprintf('Non-owner could not read animated %s: %s', $format, $body));
    self::assertSame(self::formatMimeType($format), $contentType, \sprintf('Content type mismatch for animated %s.', $format));

    $decoded = VipsImage::newFromBuffer($body, '', ['n' => -1]);
    self::assertGreaterThanOrEqual(
      2,
      (int) $decoded->get('n-pages'),
      \sprintf('Animation lost for %s after resize.', $format),
    );
  }

  #[Test]
  #[DataProvider('passThroughFormatProvider')]
  public function itServesSvgIcoTgaAsPassThrough(string $format): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->ownerToken = $this->actor('owner');

    [$uploadStatus, , $originalBytes] = $this->tryUpload($this->ownerToken, $format, true);

    if ($uploadStatus !== Response::HTTP_CREATED) {
      self::assertSame(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        $uploadStatus,
        \sprintf('%s upload returned an unexpected status: %s', $format, (string) $this->client->getResponse()->getContent()),
      );

      return;
    }

    $imageId = $this->extractId((string) $this->client->getResponse()->getContent());
    $extension = self::formatExtension($format);

    $this->client->request('GET', \sprintf('/api/media/public/%s.%s', $imageId, $extension));
    $response = $this->client->getResponse();

    self::assertSame(200, $response->getStatusCode(), \sprintf('Pass-through serve of %s failed: %s', $format, (string) $response->getContent()));

    $contentType = (string) $response->headers->get('Content-Type');
    $acceptable = $format === 'ico' ? ['image/x-icon', 'image/vnd.microsoft.icon'] : [self::formatMimeType($format)];
    self::assertContains($contentType, $acceptable, \sprintf('Unexpected content type for %s.', $format));

    $body = $this->client->getInternalResponse()->getContent();

    if ($format === 'svg') {
      self::assertStringContainsString('<svg', $body, 'Served SVG is no longer valid markup.');

      return;
    }

    self::assertSame($originalBytes, $body, \sprintf('%s body was not served byte-identical.', $format));
  }

  #[Test]
  public function itDeniesNonOwnerWithoutPublishedShareThenAllowsAfterPublish(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();

    $imageId = $this->uploadOrSkip($this->ownerToken, 'png', false);
    $signature = $this->signature()->sign($imageId, ['width' => 16]);
    $shareId = $this->createImageShareWithWidth($this->ownerToken, $imageId, 16);

    [$deniedStatus] = $this->fetchTransformedAsNonOwner($imageId, 'png', 16, $signature);
    self::assertSame(404, $deniedStatus, 'Non-owner read an unpublished share.');

    $this->publishShare($this->ownerToken, $shareId);

    [$allowedStatus] = $this->fetchTransformedAsNonOwner($imageId, 'png', 16, $signature);
    self::assertSame(200, $allowedStatus, 'Non-owner could not read a published share.');
  }

  #[Test]
  public function itServesFormatConvertedImageThroughPublishedShare(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();

    $imageId = $this->uploadOrSkip($this->ownerToken, 'png', false);
    $shareId = $this->createImageShareWithWidthAndFormat($this->ownerToken, $imageId, 16, 'webp');
    $this->publishShare($this->ownerToken, $shareId);

    $signature = $this->signature()->sign($imageId, ['width' => 16]);

    [$status, $contentType, $body] = $this->fetchTransformedAsNonOwner($imageId, 'webp', 16, $signature);

    self::assertSame(200, $status, \sprintf('Non-owner could not read cross-format share: %s', $body));
    self::assertSame('image/webp', $contentType, 'Cross-format share did not return webp content type.');

    $decoded = $this->decode($body);
    self::assertSame(
      'webpload_buffer',
      $decoded->get('vips-loader'),
      'Stored png was not re-encoded to webp through the share.',
    );
    self::assertGreaterThan(0, $decoded->width);
    self::assertLessThanOrEqual(17, $decoded->width, 'Resize not applied through cross-format share.');
  }

  #[Test]
  public function itServesOwnerCroppedAnimatedImageAsWebp(): void {
    $this->ownerToken = $this->actor('owner');

    $bytes = $this->animatedImageBytes('gif', 3, 800, 600);
    $imageId = $this->uploadOrSkip($this->ownerToken, 'gif', false, $bytes);

    [$status, $contentType, $body] = $this->fetchAsOwner(
      \sprintf('/api/image/%s.webp?width=400&height=400&crop=true', $imageId),
    );

    self::assertSame(200, $status, \sprintf('Owner could not read cropped animated image: %s', $body));
    self::assertSame('image/webp', $contentType, 'Owner cropped animated image did not return webp content type.');

    $decoded = VipsImage::newFromBuffer($body, '', ['n' => -1]);
    self::assertGreaterThanOrEqual(
      2,
      (int) $decoded->get('n-pages'),
      'Animation lost through owner cover crop.',
    );
    self::assertSame(400, $decoded->width, 'Cover crop width not applied for owner cropped animated image.');
  }

  #[Test]
  public function itKeepsAnimatedWebpAnimatedThroughWidthPreview(): void {
    $this->ownerToken = $this->actor('owner');

    $bytes = $this->animatedImageBytes('webp', 3);
    $imageId = $this->uploadOrSkip($this->ownerToken, 'webp', false, $bytes);

    [$status, $contentType, $body] = $this->fetchAsOwner(
      \sprintf('/api/image/%s.webp?width=1600', $imageId),
    );

    self::assertSame(200, $status, \sprintf('Owner could not read animated webp preview: %s', $body));
    self::assertSame('image/webp', $contentType, 'Animated webp preview did not return webp content type.');

    $decoded = VipsImage::newFromBuffer($body, '', ['n' => -1]);
    self::assertGreaterThanOrEqual(
      2,
      (int) $decoded->get('n-pages'),
      'Animation lost through width-only preview.',
    );
  }

  #[Test]
  #[DataProvider('animatedConversionProvider')]
  public function itPreservesAnimationThroughFormatConversion(string $format, string $target): void {
    $this->ownerToken = $this->actor('owner');

    $bytes = $this->animatedImageBytes($format, 3);
    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false, $bytes);
    $extension = self::formatExtension($target);

    [$status, $contentType, $body] = $this->fetchAsOwner(
      \sprintf('/api/image/%s.%s', $imageId, $extension),
    );

    self::assertSame(200, $status, \sprintf('Owner could not read animated %s as %s: %s', $format, $target, $body));
    self::assertSame(
      self::formatMimeType($target),
      $contentType,
      \sprintf('Animated %s was not served as %s.', $format, $target),
    );

    $decoded = VipsImage::newFromBuffer($body, '', ['n' => -1]);
    self::assertGreaterThanOrEqual(
      2,
      (int) $decoded->get('n-pages'),
      \sprintf('Animation lost converting %s to %s.', $format, $target),
    );
  }

  #[Test]
  public function itIgnoresQualityQueryParameter(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadOrSkip($this->ownerToken, 'jpeg', false);

    [$plainStatus, , $plainBody] = $this->fetchAsOwner(\sprintf('/api/image/%s.jpg?width=16', $imageId));
    [$status, , $body] = $this->fetchAsOwner(\sprintf('/api/image/%s.jpg?width=16&quality=10', $imageId));

    self::assertSame(200, $plainStatus);
    self::assertSame(200, $status);
    self::assertSame(\md5($plainBody), \md5($body), 'The quality parameter changed the served bytes.');
  }

  /**
   * @return iterable<string, array{0: string, 1?: bool}>
   */
  public static function taggedFormatProvider(): iterable {
    yield 'jpeg' => ['jpeg'];
    yield 'png' => ['png'];
    yield 'webp' => ['webp'];
    yield 'avif' => ['avif'];
    yield 'animated webp' => ['webp', true];
  }

  /**
   * @return iterable<string, array{0: string, 1?: bool, 2?: bool, 3?: list<string>}>
   */
  public static function losslesslyStrippedFormatProvider(): iterable {
    yield 'png' => ['png'];
    yield 'webp' => ['webp'];
    yield 'avif' => ['avif'];
    yield 'animated webp' => ['webp', true];
    yield 'palette png with transparency' => ['png', false, true, ['PLTE', 'tRNS', 'gAMA', 'pHYs']];
    yield 'lossy webp with transparency' => ['webp', false, true, ['ALPH', 'VP8 ']];
  }

  private function saveStripping(bool $strip, ?string $override = null): void {
    $this->saveSettings('image', ['maxSize' => '5M', 'stripExifMetadata' => $strip]);

    if ($override === null) {
      return;
    }

    $status = $this->apiRequest(
      'PATCH',
      '/api/user/preferences',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['image.stripExifMetadataOverride' => $override], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], (string) $this->client->getResponse()->getContent());
  }

  private function uploadAndFetchOriginal(string $format, string $bytes): string {
    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false, $bytes);

    [$status, , $body] = $this->fetchAsOwner(\sprintf('/api/image/%s.%s', $imageId, self::formatExtension($format)));
    self::assertSame(200, $status, $body);

    return $body;
  }

  private function assertMetadataRemoved(string $body): void {
    self::assertSame([], $this->metadataTraces($body), 'Metadata kept.');
    self::assertNotSame(0, $this->decode($body)->getType('icc-profile-data'), 'ICC profile lost.');
  }

  private function assertMetadataKept(string $body): void {
    $image = $this->decode($body);

    self::assertStringContainsString(self::TAGGED_COPYRIGHT, (string) $image->get('exif-ifd0-Copyright'));
    self::assertNotSame(0, $image->getType(self::TAGGED_LATITUDE), 'GPS position lost.');
    self::assertStringContainsString(self::TAGGED_CREATOR, (string) $image->get('xmp-data'));
  }

  private function assertSameAnimation(VipsImage $expected, VipsImage $actual): void {
    foreach (['n-pages', 'page-height', 'delay'] as $field) {
      self::assertSame($expected->get($field), $actual->get($field), \sprintf('%s changed.', $field));
    }
  }

  #[Test]
  #[DataProvider('taggedFormatProvider')]
  public function itServesTheOriginalWithoutMetadataWhenStrippingIsOn(string $format, bool $animated = false): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true);

    $bytes = $this->taggedImageBytes($format, $animated);
    $this->assertMetadataKept($bytes);

    $body = $this->uploadAndFetchOriginal($format, $bytes);

    $this->assertMetadataRemoved($body);

    $source = $this->decode($bytes);
    $served = $this->decode($body);
    self::assertSame($source->getType('orientation'), $served->getType('orientation'), 'Orientation lost.');

    if ($format !== 'avif') {
      self::assertSame(self::TAGGED_ORIENTATION, $served->get('orientation'));
    }
  }

  /**
   * @param list<string> $chunks
   */
  #[Test]
  #[DataProvider('losslesslyStrippedFormatProvider')]
  public function itStripsMetadataWithoutChangingPixelsOrAnimation(
    string $format,
    bool $animated = false,
    bool $transparent = false,
    array $chunks = [],
  ): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true);

    $bytes = $this->taggedImageBytes($format, $animated, $transparent);
    $body = $this->uploadAndFetchOriginal($format, $bytes);
    self::assertNotSame($bytes, $body, 'Nothing was stripped.');

    foreach ($chunks as $chunk) {
      self::assertStringContainsString($chunk, $bytes);
      self::assertStringContainsString($chunk, $body);
    }

    $options = $animated ? ['n' => -1] : [];
    $source = VipsImage::newFromBuffer($bytes, '', $options);
    $served = VipsImage::newFromBuffer($body, '', $options);

    self::assertSame(
      [$source->width, $source->height, $source->bands],
      [$served->width, $served->height, $served->bands],
    );
    self::assertSame($transparent, $source->hasAlpha());
    self::assertSame(0.0, $source->subtract($served)->abs()->max(), 'Pixels changed.');

    if ($animated) {
      self::assertSame(self::TAGGED_DELAYS, $source->get('delay'));
      self::assertSame(self::TAGGED_LOOP, $source->get('loop'));
      self::assertSame(self::TAGGED_LOOP, $served->get('loop'), 'Loop count changed.');
      $this->assertSameAnimation($source, $served);
    }
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function strippedAnimationProvider(): iterable {
    foreach (self::formatKeys(Strippable::class, Animatable::class) as $format) {
      yield $format => [$format];
    }
  }

  #[Test]
  #[DataProvider('strippedAnimationProvider')]
  public function itKeepsEveryFrameOfAStrippedAnimation(string $format): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true);

    $bytes = $this->animatedImageBytes($format);
    self::assertSame(3, $this->imageFrames($bytes));

    self::assertSame(3, $this->imageFrames($this->uploadAndFetchOriginal($format, $bytes)));
  }

  #[Test]
  #[DataProvider('taggedFormatProvider')]
  public function itServesTheUploadedBytesWhenStrippingIsOff(string $format, bool $animated = false): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(false);

    $bytes = $this->taggedImageBytes($format, $animated);
    $this->assertMetadataKept($bytes);

    self::assertSame(\md5($bytes), \md5($this->uploadAndFetchOriginal($format, $bytes)));
  }

  #[Test]
  public function itLetsTheOwnerKeepMetadataWhenStrippingIsOn(): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true, 'keep');

    $this->assertMetadataKept($this->uploadAndFetchOriginal('webp', $this->taggedImageBytes('webp')));
  }

  #[Test]
  public function itLetsTheOwnerStripMetadataWhenStrippingIsOff(): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(false, 'strip');

    $this->assertMetadataRemoved($this->uploadAndFetchOriginal('webp', $this->taggedImageBytes('webp')));
  }

  #[Test]
  public function itStripsAnAnimatedImageThatIsForciblyConverted(): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveSettings('image', [
      'maxSize' => '5M',
      'stripExifMetadata' => true,
      'forceFormatConversion' => true,
      'convertAnimatedImages' => true,
      'targetFormat' => 'webp',
    ]);

    $bytes = $this->taggedImageBytes('webp', true);
    $body = $this->uploadAndFetchOriginal('webp', $bytes);

    $this->assertMetadataRemoved($body);
    $this->assertSameAnimation(
      VipsImage::newFromBuffer($bytes, '', ['n' => -1]),
      VipsImage::newFromBuffer($body, '', ['n' => -1]),
    );
  }

  #[Test]
  public function itRejectsAnImageWhoseMetadataCannotBeRemoved(): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true);

    $tagged = $this->taggedImageBytes('webp');
    $chunks = 'WEBP' . \substr($tagged, (int) \strpos($tagged, 'VP8 ')) . 'VP8X' . \pack('V', 0);
    $bytes = 'RIFF' . \pack('V', \strlen($chunks)) . $chunks;
    self::assertSame(['copyright', 'xmp'], $this->metadataTraces($bytes));

    [$status] = $this->tryUpload($this->ownerToken, 'webp', false, $bytes);

    self::assertSame(Response::HTTP_BAD_REQUEST, $status);
    self::assertSame(200, $this->apiRequest('GET', '/api/media', $this->ownerToken));
    self::assertSame([], $this->responsePayload()['data']);
  }

  /**
   * @return iterable<string, array{0: string, 1?: bool}>
   */
  public static function hashedBeforeStripProvider(): iterable {
    yield 'png' => ['png'];
    yield 'webp' => ['webp'];
    yield 'avif' => ['avif'];
    yield 'animated webp' => ['webp', true];
  }

  private function storedHash(string $imageId): ?string {
    /** @var MediaRepositoryInterface $images */
    $images = static::getContainer()->get(MediaRepositoryInterface::class);

    return $images->oneById($imageId)->getMetadata()?->getSha1Hash();
  }

  private function strippedBytes(string $format, string $bytes): string {
    /** @var ImageFileTransformerInterface $transformer */
    $transformer = static::getContainer()->get(ImageFileTransformerInterface::class);

    $path = $this->uploadedImage($format, $bytes)->getPathname();
    $transformer->stripExifMetadata($path);

    return (string) \file_get_contents($path);
  }

  private function assertDuplicateOf(string $imageId, string $format, string $bytes): void {
    [$status] = $this->tryUpload($this->ownerToken, $format, false, $bytes);
    $body = (string) $this->client->getResponse()->getContent();

    self::assertSame(Response::HTTP_BAD_REQUEST, $status, $body);
    self::assertStringContainsString($imageId, $body);
    self::assertSame(200, $this->apiRequest('GET', '/api/media', $this->ownerToken));
    self::assertCount(1, (array) $this->responsePayload()['data']);
  }

  #[Test]
  #[DataProvider('hashedBeforeStripProvider')]
  public function itRecognizesAnImageThatWasStoredWithItsMetadata(string $format, bool $animated = false): void {
    $this->ownerToken = $this->actor('owner');
    $bytes = $this->taggedImageBytes($format, $animated);

    $this->saveStripping(false);
    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false, $bytes);
    self::assertSame(\sha1($bytes), $this->storedHash($imageId));

    $this->saveStripping(true);
    $this->assertDuplicateOf($imageId, $format, $bytes);
  }

  #[Test]
  public function itRecognizesAJpegThatWasStoredWithoutItsMetadata(): void {
    $this->ownerToken = $this->actor('owner');
    $bytes = $this->taggedImageBytes('jpeg');
    $stripped = $this->strippedBytes('jpeg', $bytes);
    self::assertNotSame($bytes, $stripped);

    $this->saveStripping(false);
    $imageId = $this->uploadOrSkip($this->ownerToken, 'jpeg', false, $stripped);
    self::assertSame(\sha1($stripped), $this->storedHash($imageId));

    $this->saveStripping(true);
    $this->assertDuplicateOf($imageId, 'jpeg', $bytes);
  }

  #[Test]
  #[DataProvider('taggedFormatProvider')]
  public function itRejectsTheSameTaggedImageUploadedTwice(string $format, bool $animated = false): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true);

    $bytes = $this->taggedImageBytes($format, $animated);
    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false, $bytes);
    [$status, , $body] = $this->fetchAsOwner(\sprintf('/api/image/%s.%s', $imageId, self::formatExtension($format)));

    self::assertSame(200, $status, $body);
    $this->assertMetadataRemoved($body);
    $this->assertDuplicateOf($imageId, $format, $bytes);
  }

  #[Test]
  #[TestWith(['tiff'])]
  #[TestWith(['heic'])]
  public function itRemovesMetadataFromAFormatThatIsAlwaysConverted(string $format): void {
    $this->ownerToken = $this->actor('owner');
    $this->saveStripping(true);

    $bytes = $this->taggedImageBytes($format);
    self::assertContains('xmp', $this->metadataTraces($bytes));
    self::assertContains('copyright', $this->metadataTraces($bytes));

    $imageId = $this->uploadOrSkip($this->ownerToken, $format, false, $bytes);
    [$status, , $body] = $this->fetchAsOwner(\sprintf('/api/image/%s.jpg', $imageId));

    self::assertSame(200, $status, $body);
    $this->assertMetadataRemoved($body);
  }
}
