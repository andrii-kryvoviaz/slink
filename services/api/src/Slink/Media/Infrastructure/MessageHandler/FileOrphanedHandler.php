<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\MessageHandler;

use Slink\Media\Infrastructure\Message\FileOrphaned;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'messenger.bus.event')]
final readonly class FileOrphanedHandler {
  public function __construct(private StorageInterface $storage) {
  }

  public function __invoke(FileOrphaned $message): void {
    $key = Key::parse($message->key);

    $this->storage->images()->delete($key);
    $this->storage->cache()->purge($key);
  }
}
