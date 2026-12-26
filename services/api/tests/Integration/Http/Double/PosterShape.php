<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\Shape\Media;
use Slink\Representation\Shape\Options;

final readonly class PosterShape implements ShapeInterface {
  public function __construct(private Media $media) {}

  #[\Override]
  public function shapes(array $ids, Options $options): array {
    return \array_map(
      static fn (array $shape): array => [...$shape, 'duration' => 12],
      $this->media->shapes($ids, new Options(viewerUserId: $options->viewerUserId)),
    );
  }
}
