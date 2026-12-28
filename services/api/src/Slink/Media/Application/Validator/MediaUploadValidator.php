<?php

declare(strict_types=1);

namespace Slink\Media\Application\Validator;

use Slink\Media\Application\Service\Upload\UploadGuard;
use Slink\Shared\Domain\Exception\SpecificationException;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\FileValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class MediaUploadValidator extends FileValidator {
  public function __construct(
    private readonly UploadGuard $guard,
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

    $reported = $this->context->getViolations()->count();

    parent::validate($value, $constraint);

    if (!$value instanceof File || $this->context->getViolations()->count() > $reported) {
      return;
    }

    try {
      $this->guard->check($value->getMimeType(), (int) $value->getSize());
    } catch (SpecificationException $refusal) {
      $this->context->buildViolation($refusal->getMessage())->addViolation();
    }
  }
}
