<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\MessageHandler;

use Doctrine\Persistence\ManagerRegistry;
use Slink\Image\Domain\Enum\ImageFeedEventType;
use Slink\Image\Domain\ValueObject\ImageTopic;
use Slink\Image\Infrastructure\Message\ImageFeedChanged;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Domain\Service\ServerSentEventPublisherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'messenger.bus.feed', fromTransport: 'feed')]
final readonly class ImageFeedChangedHandler {
  public function __construct(
    private ManagerRegistry $doctrine,
    private Processor $processor,
    private ServerSentEventPublisherInterface $publisher,
  ) {
  }

  public function __invoke(ImageFeedChanged $message): void {
    $this->doctrine->getManager('read_model')->clear();
    $resourceId = $message->resourceId;
    $resource = $this->processor->resources([$resourceId], new Options())[$resourceId] ?? null;

    if ($resource !== null && $resource['isPublic'] === true) {
      $this->publisher->publish(ImageTopic::feed(), [
        'event' => $this->eventOf($message->eventType)->value,
        'resource' => $resource,
      ], private: true);

      return;
    }

    $this->publisher->publish(ImageTopic::feed(), [
      'event' => ImageFeedEventType::Removed->value,
      'resource' => [
        'id' => $resourceId,
        'type' => $message->resourceType->value,
      ],
    ], private: true);
  }

  private function eventOf(ImageFeedEventType $eventType): ImageFeedEventType {
    if ($eventType === ImageFeedEventType::Removed) {
      return ImageFeedEventType::Updated;
    }

    return $eventType;
  }
}
