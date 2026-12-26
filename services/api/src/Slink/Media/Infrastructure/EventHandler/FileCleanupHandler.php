<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\EventHandler;

use Slink\Media\Domain\Event\MediaWasDeleted;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Infrastructure\MessageBus\Event\AbstractEventConsumer;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('event_sauce.event_consumer', ['priority' => 10])]
final class FileCleanupHandler extends AbstractEventConsumer {
  public function __construct(
    private readonly MediaRepositoryInterface $mediaRepository,
    private readonly StorageInterface $storage,
  ) {
  }

  public function handleMediaWasDeleted(MediaWasDeleted $event): void {
    try {
      if ($event->preserveOnDisk) {
        return;
      }

      try {
        $mediaView = $this->mediaRepository->oneById($event->id->toString());
      } catch (NotFoundException) {
        return;
      }

      $key = $mediaView->key();
      $attempts = 0;

      while ($attempts < 5) {
        try {
          $this->storage->images()->delete($key);
          $this->storage->cache()->purge($key);
          break;
        } catch (\Throwable) {
          $attempts++;
        }
      }
    } catch (\Throwable) {
    }
  }
}
