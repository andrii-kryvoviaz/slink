<?php

declare(strict_types=1);

namespace Slink\Comment\Application\Query\GetCommentsByResource;

use Slink\Shared\Application\Query\QueryInterface;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetCommentsByResourceQuery implements QueryInterface {
  public function __construct(
    #[Assert\NotBlank]
    #[Assert\Uuid]
    private string $resourceId,

    #[Assert\Positive]
    private int $page = 1,

    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100)]
    private int $limit = 20,
  ) {
  }

  public function getResourceId(): string {
    return $this->resourceId;
  }

  public function getPage(): int {
    return $this->page;
  }

  public function getLimit(): int {
    return $this->limit;
  }
}
