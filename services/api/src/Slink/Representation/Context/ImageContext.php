<?php

declare(strict_types=1);

namespace Slink\Representation\Context;


final readonly class ImageContext extends AbstractContext {
  /**
   * @param array<string> $groups
   * @param array<string> $imageIds
   */
  public function __construct(
    array          $groups = ['public'],
    public array   $imageIds = [],
    public ?string $viewerUserId = null,
  ) {
    parent::__construct($groups);
  }

  /**
   * @param iterable<string> $imageIds
   */
  public function withImageIds(iterable $imageIds): ImageContext {
    return new ImageContext(
      $this->getGroups(),
      iterator_to_array($imageIds),
      $this->viewerUserId,
    );
  }
}
