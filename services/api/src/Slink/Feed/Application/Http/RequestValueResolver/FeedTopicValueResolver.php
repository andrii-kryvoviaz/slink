<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Http\RequestValueResolver;

use Slink\Feed\Domain\ValueObject\FeedTopic;
use Slink\Shared\Application\Http\RequestValueResolver\AbstractTopicValueResolver;
use Slink\Shared\Domain\Contract\TopicInterface;

final readonly class FeedTopicValueResolver extends AbstractTopicValueResolver {
  protected function parse(string $value): ?TopicInterface {
    return FeedTopic::tryFrom($value);
  }
}
