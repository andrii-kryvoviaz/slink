<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RemoveItems;

use Slink\Shared\Application\Command\CommandInterface;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RemoveItemsCommand implements CommandInterface {
  /**
   * @param list<string> $resourceIds
   */
  public function __construct(
    private string $feedId,
    #[Assert\NotBlank(message: 'Select at least one image.')]
    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid()])]
    private array $resourceIds,
  ) {
  }

  public function getFeedId(): string {
    return $this->feedId;
  }

  /**
   * @return list<string>
   */
  public function getResourceIds(): array {
    return $this->resourceIds;
  }
}
