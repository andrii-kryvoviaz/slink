<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\EventConsumer;

use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\Event\AbstractEventConsumer;
use Slink\User\Domain\Event\UserWasPurged;

final class MediaPurger extends AbstractEventConsumer {
  public function __construct(
    private readonly MediaRepositoryInterface $mediaRepository,
    private readonly MediaStoreRepositoryInterface $mediaStore,
  ) {
  }

  public function handleUserWasPurged(UserWasPurged $event): void {
    foreach ($this->mediaRepository->findByUserId($event->id) as $mediaView) {
      $media = $this->mediaStore->get(ID::fromString($mediaView->getUuid()));
      $media->delete();

      $this->mediaStore->store($media);
    }
  }
}
