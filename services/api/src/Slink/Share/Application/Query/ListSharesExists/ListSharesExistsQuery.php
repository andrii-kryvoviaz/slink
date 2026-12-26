<?php

declare(strict_types=1);

namespace Slink\Share\Application\Query\ListSharesExists;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Application\Query\ListShares\ListSharesQuery;
use Slink\Share\Domain\Enum\ShareExpiryFilter;
use Slink\Share\Domain\Enum\ShareProtectionFilter;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListSharesExistsQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private ?string $searchTerm = null,
    private ?ShareExpiryFilter $expiry = null,
    private ?ShareProtectionFilter $protection = null,
    #[Assert\Choice(callback: [ListSharesQuery::class, 'typeChoices'])]
    private ?string $type = null,
    private ?string $shareableId = null,
    private ?ResourceType $shareableType = null,
  ) {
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

  public function getType(): ?ResourceType {
    return ListSharesQuery::resolveType($this->type);
  }

  public function getShareableId(): ?string {
    return $this->shareableId;
  }

  public function getShareableType(): ?ResourceType {
    return $this->shareableType;
  }
}
