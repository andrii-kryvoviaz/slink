<?php

declare(strict_types=1);

namespace Slink\Share\Application\Query\ListShares;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Enum\ShareExpiryFilter;
use Slink\Share\Domain\Enum\ShareProtectionFilter;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListSharesQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private int $limit = 10,
    #[Assert\Choice(choices: ['createdAt'])]
    private string $orderBy = 'createdAt',
    #[Assert\Choice(choices: ['asc', 'desc'])]
    private string $order = 'desc',
    private ?string $cursor = null,
    private ?string $searchTerm = null,
    private ?ShareExpiryFilter $expiry = null,
    private ?ShareProtectionFilter $protection = null,
    #[Assert\Choice(callback: [self::class, 'typeChoices'])]
    private ?string $type = null,
    private ?string $shareableId = null,
    private ?ResourceType $shareableType = null,
  ) {
  }

  public function getLimit(): int {
    return $this->limit;
  }

  public function getOrderBy(): string {
    return $this->orderBy;
  }

  public function getOrder(): string {
    return $this->order;
  }

  public function getCursor(): ?string {
    return $this->cursor;
  }

  public function getSearchTerm(): ?string {
    return $this->searchTerm;
  }

  public function getExpiry(): ?ShareExpiryFilter {
    return $this->expiry;
  }

  public function getProtection(): ?ShareProtectionFilter {
    return $this->protection;
  }

  /**
   * @return list<string>
   */
  public static function typeChoices(): array {
    return ['', 'all', ...array_map(static fn(ResourceType $type): string => $type->value, ResourceType::cases())];
  }

  public static function resolveType(?string $type): ?ResourceType {
    if ($type === null || $type === '' || $type === 'all') {
      return null;
    }

    return ResourceType::from($type);
  }

  public function getType(): ?ResourceType {
    return self::resolveType($this->type);
  }

  public function getShareableId(): ?string {
    return $this->shareableId;
  }

  public function getShareableType(): ?ResourceType {
    return $this->shareableType;
  }
}
