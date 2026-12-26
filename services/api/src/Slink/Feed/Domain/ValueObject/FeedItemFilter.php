<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Resource\Domain\Enum\ResourceType;

final readonly class FeedItemFilter {
  /**
   * @param list<ResourceType> $types
   */
  public function __construct(
    public array $types = [],
    public ?string $searchTerm = null,
    public ?string $searchBy = null,
    public ?Audience $audience = null,
  ) {
  }
}
