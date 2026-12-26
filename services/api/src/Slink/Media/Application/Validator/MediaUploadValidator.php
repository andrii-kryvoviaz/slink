<?php

declare(strict_types=1);

namespace Slink\Media\Application\Validator;

use Slink\Media\Domain\Enum\MediaFormat;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\FileValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class MediaUploadValidator extends FileValidator {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private readonly ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  #[\Override]
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$constraint instanceof MediaUpload) {
      throw new UnexpectedTypeException($constraint, MediaUpload::class);
    }

    if ($value === null) {
      $this->context->buildViolation($constraint->uploadNoFileErrorMessage)
        ->setCode((string) \UPLOAD_ERR_NO_FILE)
        ->addViolation();

      return;
    }

    $constraint->maxSize = $this->configurationProvider->get('media.maxSize');
    $constraint->mimeTypes = MediaFormat::resolveMimeTypes((int) $this->configurationProvider->get('media.allowedFormats'));

    parent::validate($value, $constraint);
  }
}
