<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;

final readonly class KnownFormats {
  /**
   * @param ServiceProviderInterface<MediaAnalyzerInterface> $analyzers
   */
  public function __construct(
    #[AutowireLocator(MediaAnalyzerInterface::class)]
    private ServiceProviderInterface $analyzers,
  ) {
  }

  /**
   * @throws UnsupportedMediaTypeException
   */
  public function ofMime(?string $mimeType): Format {
    foreach ($this->families() as $family) {
      $format = $family::ofMime($mimeType);

      if ($format !== null) {
        return $format;
      }
    }

    throw new UnsupportedMediaTypeException($mimeType);
  }

  /**
   * @return list<Format>
   */
  public function all(): array {
    return array_merge(...array_map(static fn (string $family): array => $family::cases(), $this->families()));
  }

  /**
   * @return list<class-string<Format>>
   */
  public function families(): array {
    /** @var list<class-string<Format>> */
    return array_keys($this->analyzers->getProvidedServices());
  }
}
