<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\Service;

interface CollectionScopedUrlBuilderInterface {
  public function build(string $mediaId, string $fileName, string $collectionId): string;
}
