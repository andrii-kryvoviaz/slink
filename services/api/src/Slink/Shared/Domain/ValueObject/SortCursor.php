<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\ValueObject;

final readonly class SortCursor {
  private function __construct(
    public string|int|null $key,
    public string $id,
  ) {
  }

  public static function of(string|int|null $key, string $id): self {
    return new self($key, $id);
  }

  public static function fromEncodedString(string $encodedCursor): ?self {
    $json = base64_decode($encodedCursor, true);

    if ($json === false) {
      return null;
    }

    $data = json_decode($json, true);

    if (!is_array($data) || !is_string($data['id'] ?? null) || !array_key_exists('key', $data)) {
      return null;
    }

    $key = $data['key'];

    if ($key !== null && !is_string($key) && !is_int($key)) {
      return null;
    }

    return new self($key, $data['id']);
  }

  public function encode(): string {
    return base64_encode(json_encode(['key' => $this->key, 'id' => $this->id], JSON_THROW_ON_ERROR));
  }
}
