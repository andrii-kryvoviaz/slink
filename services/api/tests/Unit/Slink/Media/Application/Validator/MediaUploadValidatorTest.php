<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Validator;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Image\Application\Service\ImageAnalyzer;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Media\Application\Service\Upload\UploadGuard;
use Slink\Media\Application\Validator\MediaUpload;
use Slink\Media\Application\Validator\MediaUploadValidator;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Policy\FormatPolicy;
use Slink\Media\Domain\Policy\SizePolicy;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<MediaUploadValidator>
 */
final class MediaUploadValidatorTest extends ConstraintValidatorTestCase {
  private const string JPEG = __DIR__ . '/../../../../../fixtures/test.jpg';

  /**
   * @var array<string, string|int>
   */
  private array $settings = [
    'media.maxSize' => '15M',
    'media.allowedFormats' => 'all',
  ];

  private string $folder;

  protected function setUp(): void {
    $this->folder = \sys_get_temp_dir() . '/slink-validator-' . \bin2hex(\random_bytes(6));
    \mkdir($this->folder);

    parent::setUp();
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->folder);

    parent::tearDown();
  }

  protected function createValidator(): MediaUploadValidator {
    $provider = $this->createStub(ConfigurationProviderInterface::class);
    $provider->method('get')->willReturnCallback(fn (string $key): string|int => $this->settings[$key]);

    $analyzers = new ServiceLocator([ImageFormat::class => fn (): ImageAnalyzer => new ImageAnalyzer($this->createStub(ImageInspectorInterface::class))]);
    $formats = new KnownFormats($analyzers);
    $policies = [new FormatPolicy($formats, $provider), new SizePolicy($provider)];

    return new MediaUploadValidator(new UploadGuard($policies, $formats));
  }

  #[Test]
  public function itAcceptsAnAllowedFormat(): void {
    $this->settings['media.allowedFormats'] = 'jpeg';

    $this->validator->validate(new File(self::JPEG), new MediaUpload());

    $this->assertNoViolation();
  }

  #[Test]
  public function itRejectsAFormatOutsideTheAllowedOnes(): void {
    $this->settings['media.allowedFormats'] = 'png';

    $this->validator->validate(new File(self::JPEG), new MediaUpload());

    self::assertCount(1, $this->messages());
    self::assertStringStartsWith('The mime type "image/jpeg" is not supported.', $this->messages()[0]);
  }

  #[Test]
  public function itRejectsAFileOfNoKnownFormat(): void {
    $this->validator->validate(new File(__FILE__), new MediaUpload());

    self::assertCount(1, $this->messages());
    self::assertStringStartsWith('The mime type "text/x-php" is not supported.', $this->messages()[0]);
  }

  #[Test]
  public function itAcceptsAFileAtTheMaxSize(): void {
    $this->settings['media.maxSize'] = '1k';

    $this->validator->validate($this->picture(1024), new MediaUpload());

    $this->assertNoViolation();
  }

  #[Test]
  public function itRejectsAFileOverTheMaxSize(): void {
    $this->settings['media.maxSize'] = '1k';

    $this->validator->validate($this->picture(1025), new MediaUpload());

    self::assertSame(['The file is too large. Allowed maximum size is 1k.'], $this->messages());
  }

  #[Test]
  public function itRejectsAMissingFile(): void {
    $this->validator->validate(null, new MediaUpload());

    self::assertSame([(string) \UPLOAD_ERR_NO_FILE], $this->codes());
  }

  #[Test]
  public function itReportsAnEmptyFileOnce(): void {
    $this->validator->validate($this->file(''), new MediaUpload());

    self::assertSame([MediaUpload::EMPTY_ERROR], $this->codes());
    self::assertSame(['An empty file is not allowed.'], $this->messages());
  }

  #[Test]
  public function itReportsAPathWithoutAFileOnce(): void {
    $this->validator->validate(new File($this->folder . '/gone.jpg', false), new MediaUpload());

    self::assertSame([MediaUpload::NOT_FOUND_ERROR], $this->codes());
  }

  #[Test]
  #[TestWith([\UPLOAD_ERR_FORM_SIZE, 'The file is too large.'])]
  #[TestWith([\UPLOAD_ERR_PARTIAL, 'The file was only partially uploaded.'])]
  public function itReportsABrokenUploadOnce(int $error, string $message): void {
    $this->settings['media.allowedFormats'] = 'png';

    $this->validator->validate($this->broken($error), new MediaUpload());

    self::assertSame([(string) $error], $this->codes());
    self::assertSame([$message], $this->messages());
  }

  #[Test]
  public function itReportsAFileThatPhpRefusedOnce(): void {
    $this->validator->validate($this->broken(\UPLOAD_ERR_INI_SIZE), new MediaUpload());

    self::assertSame([(string) \UPLOAD_ERR_INI_SIZE], $this->codes());
  }

  private function broken(int $error): UploadedFile {
    return new UploadedFile(self::JPEG, 'test.jpg', 'image/jpeg', $error, true);
  }

  private function picture(int $size): File {
    return $this->file(\str_pad((string) \file_get_contents(self::JPEG), $size, "\0"));
  }

  private function file(string $content): File {
    $path = $this->folder . '/picture.jpg';
    \file_put_contents($path, $content);

    return new File($path);
  }

  /**
   * @return list<string|null>
   */
  private function codes(): array {
    $codes = [];
    foreach ($this->context->getViolations() as $violation) {
      $codes[] = $violation->getCode();
    }

    return $codes;
  }

  /**
   * @return list<string>
   */
  private function messages(): array {
    $messages = [];
    foreach ($this->context->getViolations() as $violation) {
      $messages[] = (string) $violation->getMessage();
    }

    return $messages;
  }
}
