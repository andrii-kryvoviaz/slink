<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Service;

use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class Outcome {
  /**
   * @param list<string> $processed
   * @param list<array{id: string, reason: string}> $failed
   */
  private function __construct(
    private array $processed,
    private array $failed,
  ) {
  }

  /**
   * @param list<string> $resourceIds
   * @param list<string> $processed
   */
  public static function of(array $resourceIds, array $processed): self {
    $reason = new NotFoundException()->getMessage();

    return new self($processed, array_map(
      static fn (string $resourceId): array => ['id' => $resourceId, 'reason' => $reason],
      array_values(array_diff($resourceIds, $processed)),
    ));
  }

  /**
   * @return array{processed: list<string>, failed: list<array{id: string, reason: string}>}
   */
  public function toArray(): array {
    return [
      'processed' => $this->processed,
      'failed' => $this->failed,
    ];
  }
}
