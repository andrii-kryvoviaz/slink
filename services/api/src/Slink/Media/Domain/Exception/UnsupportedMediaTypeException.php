<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class UnsupportedMediaTypeException extends SpecificationException {
  private const string TEMPLATE = <<<'MESSAGE'
    The mime type {{ type }} is not supported.
    <a href="/help/faq#supported-image-formats"
        class="text-indigo-500 hover:text-indigo-700 mt-2 block"
    >See supported formats</a>
    MESSAGE;

  public function __construct(?string $mimeType) {
    parent::__construct(strtr(self::TEMPLATE, ['{{ type }}' => sprintf('"%s"', $mimeType)]));
  }

  public function getProperty(): string {
    return 'file';
  }
}
