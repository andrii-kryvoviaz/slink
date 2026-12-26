<?php

declare(strict_types=1);

namespace Slink\User\Application\Query\GetApiKeys;

use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\User\Domain\Repository\ApiKeyRepositoryInterface;
use Slink\User\Infrastructure\ReadModel\View\ApiKeyView;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class GetApiKeysHandler implements QueryHandlerInterface {
  public function __construct(
    private ApiKeyRepositoryInterface $apiKeyRepository,
    private NormalizerInterface $normalizer,
  ) {}

  /**
   * @return array<int, mixed>
   */
  public function __invoke(GetApiKeysQuery $query): array {
    $apiKeys = $this->apiKeyRepository->findByUserId($query->getUserId());
    return array_map(fn (ApiKeyView $apiKey): mixed => $this->normalizer->normalize($apiKey->toPayload()), $apiKeys);
  }
}
