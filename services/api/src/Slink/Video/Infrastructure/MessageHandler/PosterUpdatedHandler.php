<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\MessageHandler;

use Slink\Shared\Domain\Service\ServerSentEventPublisherInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Video\Domain\ValueObject\PosterTopic;
use Slink\Video\Infrastructure\Message\PosterUpdated;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'messenger.bus.feed', fromTransport: 'feed')]
final readonly class PosterUpdatedHandler {
  public function __construct(
    private ServerSentEventPublisherInterface $publisher,
  ) {
  }

  public function __invoke(PosterUpdated $message): void {
    $topic = PosterTopic::fromMediaId(ID::fromString($message->id));

    $this->publisher->publish($topic, ['id' => $message->id, 'poster' => $message->poster->value], private: true);
  }
}
