<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Policy;

use Slink\Media\Domain\ValueObject\Upload;
use Slink\Shared\Domain\Exception\SpecificationException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface UploadPolicy {
  /**
   * @throws SpecificationException
   */
  public function check(Upload $upload): void;
}
