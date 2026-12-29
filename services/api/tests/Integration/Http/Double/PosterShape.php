<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\Shape\Media;
use Slink\Representation\Shape\Options;

final readonly class PosterShape implements ShapeInterface {
  public function __construct(private Media $media) {}

  #[\Override]
  public function shapes(array $ids, array $publicIds, Audience $audience, Options $options = new Options()): array {
    return \array_map(
      static fn (array $shape): array => [...$shape, 'duration' => 12],
      $this->media->shapes($ids, $publicIds, $audience),
    );
  }
}
