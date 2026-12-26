<?php

declare(strict_types=1);

namespace Slink\Representation;

use DateTimeInterface;
use Slink\Feed\Domain\Item as FeedItem;
use Slink\Representation\Contract\RepresentationInterface;
use Slink\Shared\Application\Http\Item as HttpItem;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

final class Item implements RepresentationInterface, CursorAwareInterface {
  public function __construct(
    private readonly FeedItem $item,
    private readonly Data $data = new Data(),
  ) {
  }

  public function getType(): string {
    return FeedItem::class;
  }

  #[Groups(['public'])]
  public string $id {
    get => $this->item->getUuid();
  }

  #[Groups(['public'])]
  public string $itemId {
    get => $this->item->getResourceId();
  }

  #[Groups(['public'])]
  public string $itemType {
    get => $this->item->getResourceType()->value;
  }

  #[Groups(['public'])]
  public float $position {
    get => $this->item->getPosition();
  }

  #[Groups(['public'])]
  public DateTime $addedAt {
    get => $this->item->getAddedAt();
  }

  /** @var array<string, mixed>|null */
  #[Groups(['public'])]
  #[SerializedName('item')]
  public ?array $itemData {
    get {
      $item = $this->data->get('items', $this->item->getResourceId());

      if ($item instanceof HttpItem && is_array($item->resource)) {
        return $item->resource;
      }

      return is_array($item) ? $item : null;
    }
  }

  #[Groups(['public'])]
  public ?string $url {
    get {
      $url = $this->data->get('urls', $this->item->getResourceId());

      return is_string($url) ? $url : null;
    }
  }

  public function getCursorId(): string {
    return $this->item->getUuid();
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->item->getAddedAt()->toDateTimeImmutable();
  }
}
