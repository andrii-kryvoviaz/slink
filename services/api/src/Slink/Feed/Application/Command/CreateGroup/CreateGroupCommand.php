<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\CreateGroup;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateGroupCommand implements CommandInterface {
  use EnvelopedMessage;

  /**
   * @param list<string> $itemIds
   */
  public function __construct(
    private string $feedId,
    private string $name = '',
    #[Assert\NotBlank(message: 'Select at least one item.')]
    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid()])]
    private array $itemIds = [],
  ) {
  }

  public function getFeedId(): string {
    return $this->feedId;
  }

  public function getName(): string {
    return $this->name;
  }

  /**
   * @return list<string>
   */
  public function getItemIds(): array {
    return $this->itemIds;
  }
}
