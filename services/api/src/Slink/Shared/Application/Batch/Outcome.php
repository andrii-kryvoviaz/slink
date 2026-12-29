<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Batch;

final readonly class Outcome {
  /**
   * @param list<string> $processed
   * @param array<string, Reason> $failed
   */
  public function __construct(
    private array $processed,
    private array $failed,
  ) {
  }

  /**
   * @param list<string> $resourceIds
   * @param list<string> $processed
   */
  public static function of(array $resourceIds, array $processed): self {
    return new self($processed, array_fill_keys(array_diff($resourceIds, $processed), Reason::NotFound));
  }

  public function merge(self $other): self {
    return new self([...$this->processed, ...$other->processed], $this->failed + $other->failed);
  }

  /**
   * @return array{processed: list<string>, failed: list<array{id: string, reason: string}>}
   */
  public function toArray(): array {
    return [
      'processed' => $this->processed,
      'failed' => array_map(
        static fn (int|string $id, Reason $reason): array => ['id' => (string) $id, 'reason' => $reason->value],
        array_keys($this->failed),
        array_values($this->failed),
      ),
    ];
  }
}
