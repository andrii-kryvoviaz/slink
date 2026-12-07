<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\EventConsumer;

use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Image\Domain\Event\ImageWasDeleted;
use Slink\Share\Domain\Enum\ShareableType;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Slink\Shared\Infrastructure\MessageBus\Event\AbstractEventConsumer;

final class ShareRevoker extends AbstractEventConsumer {
  public function __construct(
    private readonly ShareStoreRepositoryInterface $shareStore,
    private readonly ShareRepositoryInterface $shareRepository,
  ) {
  }

  public function handleImageWasDeleted(ImageWasDeleted $event): void {
    $this->revokeShares($event->id->toString(), ShareableType::Image);
  }

  public function handleCollectionWasDeleted(CollectionWasDeleted $event): void {
    $this->revokeShares($event->id->toString(), ShareableType::Collection);
  }

  private function revokeShares(string $shareableId, ShareableType $shareableType): void {
    foreach ($this->shareRepository->findAllByShareable($shareableId, $shareableType) as $view) {
      try {
        $share = $this->shareStore->get(ID::fromString($view->getId()));
      } catch (NotFoundException) {
        continue;
      }

      $share->revoke();
      $this->shareStore->store($share);
    }
  }
}
