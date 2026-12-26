<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Validator;

use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Application\Validator\MediaUpload;
use Slink\Media\Application\Validator\MediaUploadValidator;
use Slink\Media\Domain\Enum\MediaFormat;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Symfony\Component\HttpFoundation\File\File;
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
    'media.allowedFormats' => -1,
  ];

  protected function createValidator(): MediaUploadValidator {
    $provider = $this->createStub(ConfigurationProviderInterface::class);
    $provider->method('get')->willReturnCallback(fn (string $key): string|int => $this->settings[$key]);

    return new MediaUploadValidator($provider);
  }

  #[Test]
  public function itAcceptsAnAllowedFormat(): void {
    $this->settings['media.allowedFormats'] = MediaFormat::Jpeg->bit();

    $this->validator->validate(new File(self::JPEG), new MediaUpload());

    $this->assertNoViolation();
  }

  #[Test]
  public function itRejectsAFormatOutsideTheAllowedOnes(): void {
    $this->settings['media.allowedFormats'] = MediaFormat::Png->bit();

    $this->validator->validate(new File(self::JPEG), new MediaUpload());

    self::assertSame([MediaUpload::INVALID_MIME_TYPE_ERROR], $this->codes());
  }

  #[Test]
  public function itRejectsAFileOfNoKnownFormat(): void {
    $this->validator->validate(new File(__FILE__), new MediaUpload());

    self::assertSame([MediaUpload::INVALID_MIME_TYPE_ERROR], $this->codes());
  }

  #[Test]
  public function itRejectsAFileOverTheMaxSize(): void {
    $this->settings['media.maxSize'] = '500';

    $this->validator->validate(new File(self::JPEG), new MediaUpload());

    self::assertSame([MediaUpload::TOO_LARGE_ERROR], $this->codes());
  }

  #[Test]
  public function itRejectsAMissingFile(): void {
    $this->validator->validate(null, new MediaUpload());

    self::assertSame([(string) \UPLOAD_ERR_NO_FILE], $this->codes());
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
}
