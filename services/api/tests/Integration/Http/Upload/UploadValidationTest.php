<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Upload;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1227')]
final class UploadValidationTest extends HttpTestCase {
  use ImageFormatFixtures;

  private string $token = '';

  private function upload(UploadedFile $file, string $field = 'image'): int {
    return $this->send([$field => $file]);
  }

  /**
   * @param array<string, UploadedFile> $files
   * @param array<string, string> $fields
   */
  private function send(array $files, array $fields = []): int {
    $this->client->request(
      'POST',
      '/api/media',
      $fields,
      $files,
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token],
    );

    return $this->client->getResponse()->getStatusCode();
  }

  private function violation(): string {
    /** @var array{error: array{violations: list<array{property: string, message: string}>}} $payload */
    $payload = $this->responsePayload();
    self::assertSame(['file'], $this->violatedProperties());

    return $payload['error']['violations'][0]['message'];
  }

  private function textFile(): UploadedFile {
    $temp = (string) \tempnam(\sys_get_temp_dir(), 'slink_upload_') . '.txt';
    \file_put_contents($temp, 'this is definitely not an image payload');

    return new UploadedFile($temp, 'note.txt', 'text/plain', null, true);
  }

  private function corruptImage(): UploadedFile {
    $temp = (string) \tempnam(\sys_get_temp_dir(), 'slink_upload_') . '.png';
    \file_put_contents($temp, "\x89PNG\r\n\x1a\n" . \str_repeat("\x00", 64));

    return new UploadedFile($temp, 'broken.png', 'image/png', null, true);
  }

  private function oversizedPng(int $padding): UploadedFile {
    $temp = (string) \tempnam(\sys_get_temp_dir(), 'slink_upload_') . '.png';

    $width = 2;
    $height = 2;

    $ihdr = \pack('N', $width)
      . \pack('N', $height)
      . \chr(8)
      . \chr(2)
      . \chr(0)
      . \chr(0)
      . \chr(0);

    $raw = '';
    for ($y = 0; $y < $height; $y++) {
      $raw .= \chr(0);
      for ($x = 0; $x < $width * 3; $x++) {
        $raw .= \chr(0);
      }
    }

    $compressed = \gzcompress($raw, 9);
    if ($compressed === false) {
      throw new \RuntimeException('Unable to compress test image data.');
    }

    $text = "Comment\x00" . \str_repeat('A', $padding);

    $png = "\x89PNG\r\n\x1a\n"
      . $this->pngChunk('IHDR', $ihdr)
      . $this->pngChunk('IDAT', $compressed)
      . $this->pngChunk('tEXt', $text)
      . $this->pngChunk('IEND', '');

    \file_put_contents($temp, $png);

    return new UploadedFile($temp, 'large.png', 'image/png', null, true);
  }

  private function pngChunk(string $type, string $data): string {
    return \pack('N', \strlen($data))
      . $type
      . $data
      . \pack('N', \crc32($type . $data));
  }

  private function sampleGif(): UploadedFile {
    $temp = (string) \tempnam(\sys_get_temp_dir(), 'slink_upload_') . '.gif';

    $gif = \base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);

    \file_put_contents($temp, $gif);

    return new UploadedFile($temp, 'sample.gif', 'image/gif', null, true);
  }

  #[Test]
  public function nonImageFileIsRejected(): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->upload($this->textFile()));
  }

  #[Test]
  public function corruptImageIsRejected(): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->upload($this->corruptImage()));
  }

  #[Test]
  public function anImageWhoseSizeCannotBeReadIsRejected(): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->upload($this->uploadedImage('gif', \substr($this->imageBytes('gif'), 0, 8))));
    self::assertSame('This image could not be read. It may be damaged or incomplete.', $this->violation());
  }

  #[Test]
  #[TestWith(['gif', null, 32, 32], 'a picture whose canvas is empty in its header')]
  #[TestWith(['svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 30"><path d="M0 0h40v30z"/></svg>', 40, 30], 'a drawing with a view box only')]
  #[TestWith(['svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 0, 0], 'a drawing without any size')]
  public function anImageWithoutASizeInItsHeaderIsAccepted(string $format, ?string $bytes, int $width, int $height): void {
    $this->token = $this->actor('owner');
    $bytes ??= \substr_replace($this->imageBytes($format), "\0\0\0\0", 6, 4);

    self::assertSame(201, $this->upload($this->uploadedImage($format, $bytes)));
    self::assertSame(200, $this->apiRequest('GET', '/api/media', $this->token));

    /** @var array{data: list<array{media: array{width: int, height: int}}>} $payload */
    $payload = $this->responsePayload();
    self::assertSame([$width, $height], [$payload['data'][0]['media']['width'], $payload['data'][0]['media']['height']]);
  }

  #[Test]
  public function oversizedImageIsRejected(): void {
    $this->token = $this->actor('owner');

    $file = $this->oversizedPng(6 * 1024 * 1024);
    self::assertGreaterThan(5 * 1024 * 1024, (int) $file->getSize());

    self::assertSame(422, $this->upload($file));
  }

  /**
   * @param list<int> $expected
   */
  #[Test]
  #[TestWith(['1M', [413, 422]])]
  #[TestWith(['2M', [200, 201]])]
  public function theMediaMaxSizeDecidesWhetherAnUploadIsAccepted(string $maxSize, array $expected): void {
    $this->token = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => $maxSize]);

    self::assertContains($this->upload($this->oversizedPng(1536 * 1024)), $expected);
  }

  #[Test]
  #[TestWith(['1G'])]
  #[TestWith(['20m'])]
  #[TestWith(['20971520'])]
  public function aSizeFromTheEnvironmentAppliesToEveryWayToUpload(string $size): void {
    $this->useEnv(['MEDIA_MAX_SIZE' => $size]);
    $token = $this->actor('owner');
    $key = $this->createApiKey($token)['key'];

    self::assertSame(201, $this->uploadImageWithFields($token, []), (string) $this->client->getResponse()->getContent());
    self::assertSame(201, $this->uploadImageWithFields($key, [], '/api/external/upload'), (string) $this->client->getResponse()->getContent());
    self::assertSame(201, $this->sendJson('POST', '/api/upload/chunked', $token, [
      'fileName' => 'a.png',
      'totalSize' => 20 * 1024 * 1024,
      'mimeType' => 'image/png',
    ]), (string) $this->client->getResponse()->getContent());
  }

  #[Test]
  public function disallowedFormatIsRejectedWhenAllowedFormatsRestricted(): void {
    $this->token = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '5M', 'allowedFormats' => 'png']);

    self::assertSame(422, $this->upload($this->sampleGif()));
  }

  #[Test]
  public function allowedFormatPassesWhenAllowedFormatsRestricted(): void {
    $this->token = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '5M', 'allowedFormats' => 'png']);

    self::assertContains($this->upload($this->sampleImage()), [200, 201]);
  }

  #[Test]
  public function theEnvironmentDecidesTheAllowedFormatsWhenNothingWasSaved(): void {
    $this->useEnv(['MEDIA_ALLOWED_FORMATS' => 'jpg,png']);
    $this->token = $this->actor('owner');

    self::assertSame(201, $this->upload($this->uploadedImage('jpeg')));
    self::assertSame(422, $this->upload($this->sampleGif()));
    self::assertStringContainsString('The mime type "image/gif" is not supported.', $this->violation());
  }

  #[Test]
  #[TestWith(['file'])]
  #[TestWith(['image'])]
  public function anUnknownFormatIsRejectedWithTheSupportedFormats(string $field): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->upload($this->textFile(), $field));
    self::assertSame(
      <<<'MESSAGE'
        The mime type "text/plain" is not supported.
        <a href="/help/faq#supported-image-formats"
            class="text-indigo-500 hover:text-indigo-700 mt-2 block"
        >See supported formats</a>
        MESSAGE,
      $this->violation(),
    );
  }

  #[Test]
  #[TestWith(['file'])]
  #[TestWith(['image'])]
  public function aFormatOutsideTheAllowedFormatsIsRejected(string $field): void {
    $this->token = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '5M', 'allowedFormats' => 'png']);

    self::assertSame(422, $this->upload($this->sampleGif(), $field));
    self::assertStringContainsString('The mime type "image/gif" is not supported.', $this->violation());
  }

  #[Test]
  #[TestWith(['file'])]
  #[TestWith(['image'])]
  public function aFileOverTheMaxSizeIsRejected(string $field): void {
    $this->token = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '1M']);

    self::assertSame(422, $this->upload($this->oversizedPng(1536 * 1024), $field));
    self::assertSame('The file is too large. Allowed maximum size is 1M.', $this->violation());
  }

  #[Test]
  public function fileWinsWhenBothFieldsAreSent(): void {
    $this->token = $this->actor('owner');

    self::assertSame(201, $this->send(['image' => $this->textFile(), 'file' => $this->sampleImage()]));
    self::assertSame(422, $this->send(['image' => $this->sampleImage(), 'file' => $this->textFile()]));
    self::assertStringContainsString('The mime type "text/plain" is not supported.', $this->violation());
  }

  #[Test]
  public function imageIsUsedWhenTheFileFieldHoldsText(): void {
    $this->token = $this->actor('owner');

    self::assertSame(201, $this->send(['image' => $this->sampleImage()], ['file' => 'screenshot.png']));
  }

  /**
   * @param array<string, string> $fields
   */
  #[Test]
  #[TestWith([[]])]
  #[TestWith([['isPublic' => 'true']])]
  #[TestWith([['file' => 'screenshot.png']])]
  #[TestWith([['image' => 'screenshot.png']])]
  public function anUploadWithoutAFileNamesTheFileField(array $fields): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->send([], $fields));
    self::assertSame('No file was uploaded.', $this->violation());
  }

  #[Test]
  #[TestWith(['tagIds'])]
  #[TestWith(['collectionIds'])]
  public function aMistypedListIsNamedInsteadOfTheFile(string $field): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->send(['file' => $this->sampleGif()], [$field => 'x']));
    self::assertSame([$field], $this->violatedProperties());
  }

  #[Test]
  #[TestWith(['maybe'])]
  #[TestWith(['null'])]
  #[TestWith(['undefined'])]
  #[TestWith(['private'])]
  public function anUnknownVisibilityIsRejected(string $value): void {
    $this->token = $this->actor('owner');

    self::assertSame(422, $this->send(['file' => $this->sampleImage()], ['isPublic' => $value]));
    self::assertSame(['isPublic'], $this->violatedProperties());
  }
}
