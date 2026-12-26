<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BatchReassignMediaCommand implements CommandInterface {
  use EnvelopedMessage;

  /**
   * @param array<string, array{tagIds?: string[], collectionIds?: string[]}> $assignments
   */
  public function __construct(
    #[Assert\NotBlank]
    private array $assignments,
  ) {}

  /**
   * @return array<string>
   */
  public function getImageIds(): array {
    return array_keys($this->assignments);
  }

  /**
   * @return array<string>|null
   */
  public function getTagIdsForImage(string $mediaId): ?array {
    return $this->assignments[$mediaId]['tagIds'] ?? null;
  }

  /**
   * @return array<string>|null
   */
  public function getCollectionIdsForImage(string $mediaId): ?array {
    $ids = $this->assignments[$mediaId]['collectionIds'] ?? null;

    if ($ids === null) {
      return null;
    }

    return \array_values(\array_unique($ids));
  }
}
