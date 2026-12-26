<?php

declare(strict_types=1);

namespace Slink\Notification\Application\Query\GetNotifications;

use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Notification\Domain\Repository\NotificationRepositoryInterface;
use Slink\Notification\Infrastructure\ReadModel\View\NotificationView;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Application\Security\Viewer;

final readonly class GetNotificationsHandler implements QueryHandlerInterface {
  private const int PREVIEW_SIZE = 80;

  public function __construct(
    private NotificationRepositoryInterface $notificationRepository,
    private ShareUrlBuilderInterface $shareUrlBuilder,
    private PublicImageUrlBuilderInterface $publicUrlBuilder,
  ) {
  }

  public function __invoke(GetNotificationsQuery $query, string $userId): Collection {
    $paginator = $this->notificationRepository->findByUserId(
      $userId,
      $query->getFilter(),
      $query->getPage(),
      $query->getLimit(),
    );

    $notifications = iterator_to_array($paginator);
    $total = $paginator->count();

    $items = array_map(fn(NotificationView $notification) => Item::fromEntity($notification, [
      'reference' => [...$notification->getReferenceSummary(), 'previewUrl' => $this->previewUrl($notification)],
    ]), $notifications);

    return new Collection(
      $query->getPage(),
      $query->getLimit(),
      $total,
      $items,
    );
  }

  private function previewUrl(NotificationView $notification): ?string {
    $image = $notification->getReference();

    if (Viewer::fromIdentifier($notification->getUserId())->owns($image)) {
      return $this->shareUrlBuilder
        ->buildTargetPath($image->getUuid(), $image->getFileName(), self::PREVIEW_SIZE, self::PREVIEW_SIZE, true, 'webp')
        ->toString();
    }

    if ($image->getAttributes()->isPublic()) {
      return $this->publicUrlBuilder->thumbnail($image->getUuid());
    }

    return null;
  }
}
