<?php

declare(strict_types=1);

namespace Slink\Notification\Application\Query\GetNotifications;

use Slink\Media\Domain\Enum\Rendition;
use Slink\Media\Domain\Service\PublicUrlBuilderInterface;
use Slink\Notification\Domain\Repository\NotificationRepositoryInterface;
use Slink\Notification\Infrastructure\ReadModel\View\NotificationView;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class GetNotificationsHandler implements QueryHandlerInterface {
  public function __construct(
    private NotificationRepositoryInterface $notificationRepository,
    private ResourceAdapterLocator $adapters,
    private VisibilityInterface $visibility,
    private ShareUrlBuilderInterface $shareUrlBuilder,
    private PublicUrlBuilderInterface $publicUrlBuilder,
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
   * @param array<string, Card> $cards
   * @param list<string> $publicIds
   * @return array{id: string, type: string, fileName: ?string, title: ?string, link: ?string, previewUrl: ?string, poster?: string}
   */
  private function reference(NotificationView $notification, array $cards, array $publicIds): array {
    $resource = $notification->getReference();
    $id = $resource->getUuid();
    $card = $cards[$id] ?? null;

    $reference = [
      'id' => $id,
      'type' => $resource->getType()->value,
      'fileName' => $card?->title,
      'title' => $card?->title,
      'link' => $card?->link,
      'previewUrl' => $this->previewUrl($resource, $notification->getUserId(), $card?->preview, in_array($id, $publicIds, true)),
    ];

    if ($card?->poster === null) {
      return $reference;
    }

    return [...$reference, 'poster' => $card->poster];
  }

  private function previewUrl(ResourceView $resource, string $userId, ?string $preview, bool $isPublic): ?string {
    if ($preview === null) {
      return null;
    }

    if ($resource->isOwnedBy(ID::fromUnknown($userId))) {
      return $this->shareUrlBuilder
        ->buildTargetPath($resource->getUuid(), $preview, Rendition::Thumbnail->variant())
        ->toString();
    }

    if ($isPublic) {
      return $this->publicUrlBuilder->thumbnail($resource->getUuid());
    }

    return null;
  }
}
