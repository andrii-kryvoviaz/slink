<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class FileTooLargeException extends SpecificationException {
  public function __construct(string $limit) {
    parent::__construct(sprintf('The file is too large. Allowed maximum size is %s.', $limit));
  }

  public function getProperty(): string {
    return 'file';
  }
}
