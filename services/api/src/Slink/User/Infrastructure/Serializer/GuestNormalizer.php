<?php

declare(strict_types=1);

namespace Slink\User\Infrastructure\Serializer;

use Slink\User\Domain\ValueObject\GuestUser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class GuestNormalizer implements NormalizerInterface {
  public function __construct(
    #[Autowire(service: 'serializer.normalizer.object')]
    private NormalizerInterface $normalizer,
  ) {
  }

  /**
   * @param GuestUser $data
   * @param array<string, mixed> $context
   * @return array<string, mixed>|string|int|float|bool|\ArrayObject|null
   */
  public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null {
    return $this->normalizer->normalize($data, $format, $context);
  }

  public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool {
    return !empty($context['groups']) && $data instanceof GuestUser;
  }

  /** @return array<class-string, bool> */
  public function getSupportedTypes(?string $format): array {
    return [
      GuestUser::class => false,
    ];
  }
}
