<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Shared\Domain\Service\ServerSentEventPublisherInterface;

final class NullServerSentEventPublisher implements ServerSentEventPublisherInterface {
  /**
   * @param array<string, mixed> $data
   */
  #[\Override]
  public function publish(TopicInterface $topic, array $data, bool $private = false): void {
  }
}
