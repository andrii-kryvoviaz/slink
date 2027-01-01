<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Video\Infrastructure\Message\PosterRequested;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsEntityListener(event: Events::postPersist, method: 'postPersist', entity: MediaView::class, entityManager: 'read_model')]
final readonly class PosterRequestListener {
  public function __construct(
    #[Autowire(service: 'messenger.bus.event')]
    private MessageBusInterface $messageBus,
  ) {
  }

  public function postPersist(MediaView $media): void {
    $kind = $media->getMetadata()?->getKind();

    if (!$kind instanceof Video || $kind->poster() !== Poster::Pending) {
      return;
    }

    $this->messageBus->dispatch(new PosterRequested($media->getUuid()));
  }
}
