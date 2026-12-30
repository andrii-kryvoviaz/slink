<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\MessageHandler;

use Psr\EventDispatcher\EventDispatcherInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Feed\Domain\Event\CollectionsWereChanged;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Shared\Application\Persistence\TransactionInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Video\Infrastructure\Message\PosterRequested;
use Slink\Video\Infrastructure\Message\PosterUpdated;
use Slink\Video\Infrastructure\Service\PosterGenerator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'messenger.bus.event')]
final readonly class PosterRequestedHandler {
  public function __construct(
    private MediaStoreRepositoryInterface $media,
    private StorageInterface $storage,
    private PosterGenerator $posters,
    private ContentRepositoryInterface $contents,
    private CollectionCoverGeneratorInterface $covers,
    private EventDispatcherInterface $events,
    private TransactionInterface $transaction,
    #[Autowire(service: 'messenger.bus.feed')]
    private MessageBusInterface $feed,
  ) {
  }

  public function __invoke(PosterRequested $message): void {
    $id = ID::fromString($message->id);
    $media = $this->find($id);

    if ($media === null) {
      return;
    }

    $video = $media->getMetadata()->getKind();

    if (!$video instanceof Video) {
      return;
    }

    if (!$video->hasPoster()) {
      $this->make($id, $media, $video);
    }

    foreach ($this->contents->getCollectionIdsHolding($id->toString()) as $collection) {
      $this->covers->invalidateCover($collection);
    }
  }

  #[AsEventListener]
  public function abandon(WorkerMessageFailedEvent $event): void {
    $message = $event->getEnvelope()->getMessage();

    if ($event->willRetry() || !$message instanceof PosterRequested) {
      return;
    }

    try {
      $this->transaction->run(fn () => $this->update($this->media->get(ID::fromString($message->id)), Poster::None));
    } catch (NotFoundException|\LogicException) {
      return;
    }
  }

  private function make(ID $id, Media $media, Video $video): void {
    $poster = Key::parse($media->previewFile());
    $original = Key::parse($media->getAttributes()->getFileName());
    $image = $this->posters->generate($original, $video);

    if ($image === null) {
      throw new UnrecoverableMessageHandlingException('The video has no usable frame.');
    }

    $this->storage->files()->write($poster, $image);

    try {
      $this->transaction->run(fn () => $this->update($media, Poster::Ready));
    } catch (NotFoundException) {
      if ($this->find($id) === null) {
        $this->discard($poster);
      }
    }
  }

  private function find(ID $id): ?Media {
    try {
      return $this->media->get($id);
    } catch (NotFoundException) {
      return null;
    }
  }

  /**
   * @throws NotFoundException
   */
  private function update(Media $media, Poster $poster): void {
    $id = $media->aggregateRootId()->toString();
    $media->updatePoster($poster);
    $this->media->store($media);

    if ($poster === Poster::Ready) {
      $this->events->dispatch(new CollectionsWereChanged($this->contents->getCollectionIdsHolding($id)));
    }

    $this->feed->dispatch(new PosterUpdated($id, $poster));
  }

  private function discard(Key $poster): void {
    $this->storage->files()->delete($poster);
    $this->storage->cache()->purge($poster);
  }
}
