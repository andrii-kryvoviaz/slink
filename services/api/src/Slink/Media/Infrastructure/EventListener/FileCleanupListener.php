<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Slink\Media\Infrastructure\Message\FileOrphaned;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsEntityListener(event: Events::postRemove, method: 'postRemove', entity: MediaView::class, entityManager: 'read_model')]
final readonly class FileCleanupListener {
  public function __construct(
    #[Autowire(service: 'messenger.bus.event')]
    private MessageBusInterface $messageBus,
  ) {
  }

  public function postRemove(MediaView $media): void {
    if ($media->isPreserved()) {
      return;
    }

    foreach ($media->files() as $key) {
      $this->messageBus->dispatch(new FileOrphaned($key->toString()));
    }
  }
}
