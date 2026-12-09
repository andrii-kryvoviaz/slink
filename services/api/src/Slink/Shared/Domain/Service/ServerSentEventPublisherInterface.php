<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Service;

use Slink\Shared\Domain\Contract\TopicInterface;

interface ServerSentEventPublisherInterface {
  /**
   * @param array<string, mixed> $data
   */
  public function publish(TopicInterface $topic, array $data, bool $private = false): void;
}
