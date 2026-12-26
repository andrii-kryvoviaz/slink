<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchDeleteMedia;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BatchDeleteMediaCommand implements CommandInterface {
  use EnvelopedMessage;

  /**
   * @param array<string> $mediaIds
   */
  public function __construct(
    #[Assert\NotBlank]
    #[Assert\All([new Assert\Uuid()])]
    private array $mediaIds,
    #[Assert\Type('boolean')]
    private bool $preserveOnDisk = false,
  ) {}

  /**
   * @return array<string>
   */
  public function mediaIds(): array {
    return $this->mediaIds;
  }

  public function preserveOnDisk(): bool {
    return $this->preserveOnDisk;
  }
}
