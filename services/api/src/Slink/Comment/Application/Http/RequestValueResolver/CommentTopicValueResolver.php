<?php

declare(strict_types=1);

namespace Slink\Comment\Application\Http\RequestValueResolver;

use Slink\Comment\Domain\ValueObject\CommentTopic;
use Slink\Shared\Application\Http\RequestValueResolver\AbstractTopicValueResolver;
use Slink\Shared\Domain\Contract\TopicInterface;

final readonly class CommentTopicValueResolver extends AbstractTopicValueResolver {
  protected function parse(string $value): ?TopicInterface {
    return CommentTopic::tryFrom($value);
  }
}
