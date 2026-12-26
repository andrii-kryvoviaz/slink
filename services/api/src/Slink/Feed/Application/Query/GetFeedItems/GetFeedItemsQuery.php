<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Query\GetFeedItems;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetFeedItemsQuery implements QueryInterface {
  use EnvelopedMessage;

  /**
   * @param list<string> $type
   */
  public function __construct(
    private string  $feedId = '',
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100)]
    private int     $limit = 10,
    private ?string $cursor = null,
    #[Assert\All(new Assert\Choice(callback: [ResourceType::class, 'values']))]
    private array   $type = [],
    private ?string $searchTerm = null,
    private ?string $searchBy = null,
  ) {
  }

  public function withFeed(string $feedId): self {
    return new self($feedId, $this->limit, $this->cursor, $this->type, $this->searchTerm, $this->searchBy);
  }

  public function getFeedId(): string {
    return $this->feedId;
  }

  public function getLimit(): int {
    return $this->limit;
  }

  public function getCursor(): ?string {
    return $this->cursor;
  }

  /**
   * @return list<string>
   */
  public function getType(): array {
    return $this->type;
  }

  public function getSearchTerm(): ?string {
    return $this->searchTerm;
  }

  public function getSearchBy(): ?string {
    return $this->searchBy;
  }
}
