<?php

declare(strict_types=1);

namespace Slink\Notification\Application\Query\GetNotifications;

use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Notification\Domain\Repository\NotificationRepositoryInterface;
use Slink\Notification\Infrastructure\ReadModel\View\NotificationView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Application\Security\Viewer;

final readonly class GetNotificationsHandler implements QueryHandlerInterface {
  private const int PREVIEW_SIZE = 80;

  public function __construct(
    private NotificationRepositoryInterface $notificationRepository,
    private ResourceAdapterLocator $adapters,
    private VisibilityInterface $visibility,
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

    /** @var list<NotificationView> $notifications */
    $notifications = iterator_to_array($paginator, false);
    $total = $paginator->count();

    $resources = array_map(
      static fn(NotificationView $notification): ResourceView => $notification->getReference(),
      $notifications,
    );
    $cards = $this->adapters->resolve($resources);
    $publicIds = $this->visibility->among(array_keys($cards));

    $items = array_map(
      fn(NotificationView $notification): Item => Item::fromEntity($notification, [
        'reference' => $this->reference($notification, $cards, $publicIds),
      ]),
      $notifications,
    );

    return new Collection(
      $query->getPage(),
      $query->getLimit(),
      $total,
      $items,
    );
  }

  /**
   * @param array<string, array{title: string, cover: ?string, link: string}> $cards
   * @param list<string> $publicIds
   * @return array{id: string, type: string, fileName: ?string, title: ?string, link: ?string, previewUrl: ?string}
   */
  private function reference(NotificationView $notification, array $cards, array $publicIds): array {
    $resource = $notification->getReference();
    $id = $resource->getUuid();
    $card = $cards[$id] ?? null;

    return [
      'id' => $id,
      'type' => $resource->getType()->value,
      'fileName' => $card['title'] ?? null,
      'title' => $card['title'] ?? null,
      'link' => $card['link'] ?? null,
      'previewUrl' => $this->previewUrl($resource, $notification->getUserId(), $card['title'] ?? null, in_array($id, $publicIds, true)),
    ];
  }

  private function previewUrl(ResourceView $resource, string $userId, ?string $fileName, bool $isPublic): ?string {
    if ($fileName === null || $resource->getType() !== ResourceType::Image) {
      return null;
    }

    if (Viewer::fromIdentifier($userId)->owns($resource)) {
      return $this->shareUrlBuilder
        ->buildTargetPath($resource->getUuid(), $fileName, self::PREVIEW_SIZE, self::PREVIEW_SIZE, true, 'webp')
        ->toString();
    }

    if ($isPublic) {
      return $this->publicUrlBuilder->thumbnail($resource->getUuid());
    }

    return null;
  }
}
