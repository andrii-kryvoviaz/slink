<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\MessageHandler;

use Doctrine\Persistence\ManagerRegistry;
use Slink\Feed\Domain\Enum\ResourceFeedEventType;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Feed\Domain\ValueObject\FeedTopic;
use Slink\Feed\Infrastructure\Message\ResourceFeedChanged;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Domain\Service\ServerSentEventPublisherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'messenger.bus.feed', fromTransport: 'feed')]
final readonly class ResourceFeedChangedHandler {
  public function __construct(
    private ManagerRegistry $doctrine,
    private Processor $processor,
    private ServerSentEventPublisherInterface $publisher,
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
  ) {
  }

  public function __invoke(ResourceFeedChanged $message): void {
    try {
      $this->publisher->publish(FeedTopic::explore(), $this->payload($message), private: true);
    } catch (\Throwable $exception) {
      throw new \RuntimeException(\sprintf(
        'Delivery of resource %s to %s failed: %s',
        $message->resourceId,
        FeedTopic::explore(),
        $exception->getMessage(),
      ), previous: $exception);
    }
  }

  /**
   * @return array<string, mixed>
   */
  private function payload(ResourceFeedChanged $message): array {
    $this->doctrine->getManager('read_model')->clear();
    $resourceId = $message->resourceId;
    $resource = $this->processor->published([$resourceId], Audience::guest(opensPublic: true), new Options(counted: false))[$resourceId] ?? null;

    if ($resource !== null) {
      return [
        'event' => $this->eventOf($message->eventType)->value,
        ...$this->placement($message),
        'resource' => $resource,
      ];
    }

    return [
      'event' => ResourceFeedEventType::Removed->value,
      'resource' => [
        'id' => $resourceId,
        'type' => $message->resourceType->value,
      ],
    ];
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function placement(ResourceFeedChanged $message): array {
    if ($message->eventType !== ResourceFeedEventType::Added) {
      return [];
    }

    $item = $this->items->findByResource($this->feeds->explore()->getUuid(), $message->resourceId);

    if ($item === null) {
      return [];
    }

    return ['item' => $this->processor->envelope($item)];
  }

  private function eventOf(ResourceFeedEventType $eventType): ResourceFeedEventType {
    if ($eventType === ResourceFeedEventType::Removed) {
      return ResourceFeedEventType::Updated;
    }

    return $eventType;
  }
}
