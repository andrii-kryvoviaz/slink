<?php

declare(strict_types=1);

namespace Slink\Image\Application\Http\RequestValueResolver;

use Slink\Image\Domain\ValueObject\ImageTopic;
use Slink\Shared\Application\Http\RequestValueResolver\AbstractTopicValueResolver;
use Slink\Shared\Domain\Contract\TopicInterface;

final readonly class ImageTopicValueResolver extends AbstractTopicValueResolver {
  protected function parse(string $value): ?TopicInterface {
    return ImageTopic::tryFrom($value);
  }
}
