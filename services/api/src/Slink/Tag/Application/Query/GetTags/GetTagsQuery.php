<?php

declare(strict_types=1);

namespace Slink\Tag\Application\Query\GetTags;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetTagsQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    #[Assert\NotBlank]
    #[Assert\Uuid]
    private string $mediaId,
  ) {
  }

  public function getMediaId(): string {
    return $this->mediaId;
  }
}