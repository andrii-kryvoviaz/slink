<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload;

use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Policy\UploadPolicy;
use Slink\Media\Domain\ValueObject\Upload;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class UploadGuard {
  /**
   * @param iterable<UploadPolicy> $policies
   */
  public function __construct(
    #[AutowireIterator(UploadPolicy::class)]
    private iterable $policies,
    private KnownFormats $formats,
  ) {
  }

  public function check(?string $mimeType, int $size): void {
    $upload = new Upload($this->formats->ofMime($mimeType), (string) $mimeType, $size);

    foreach ($this->policies as $policy) {
      $policy->check($upload);
    }
  }
}
