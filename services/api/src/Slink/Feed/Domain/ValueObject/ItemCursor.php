<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use DateTimeZone;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Item;
use Slink\Shared\Domain\ValueObject\Cursor;

final readonly class ItemCursor {
  private function __construct(
    public string|float $key,
    public string $id,
  ) {
  }

  public static function fromItem(Item $item, FeedType $type): self {
    if ($type === FeedType::Explore) {
      $addedAt = $item->getAddedAt()->setTimezone(new DateTimeZone('UTC'));

      return new self($addedAt->format('Y-m-d H:i:s.u'), $item->getUuid());
    }

    return new self($item->getPosition()->value, $item->getUuid());
  }

  public static function decode(?string $encoded, FeedType $type): ?self {
    if ($encoded === null) {
      return null;
    }

    $json = base64_decode($encoded, true);

    if ($json === false) {
      return null;
    }

    $data = json_decode($json, true);

    if (!is_array($data) || !is_string($data['id'] ?? null)) {
      return null;
    }

    $key = $data['key'] ?? null;

    if ($type === FeedType::Explore) {
      if (!is_string($key) || Cursor::dateOf($key) === null) {
        return null;
      }

      return new self($key, $data['id']);
    }

    if (is_int($key) || is_float($key)) {
      return new self((float) $key, $data['id']);
    }

    return null;
  }

  public function encode(): string {
    return base64_encode(json_encode(['key' => $this->key, 'id' => $this->id], JSON_THROW_ON_ERROR));
  }
}
