<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UntagMedia;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UntagMediaCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    #[Assert\NotBlank]
    #[Assert\Uuid]
    private string $mediaId,

    #[Assert\NotBlank]
    #[Assert\Uuid]
    private string $tagId,
  ) {}

  public function getMediaId(): string {
    return $this->mediaId;
  }

  public function getTagId(): string {
    return $this->tagId;
  }
}