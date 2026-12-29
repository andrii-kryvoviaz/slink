<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Slink\Collection\Domain\Service\CollectionScopedUrlBuilderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CollectionScopedUrlBuilderInterface::class)]
final readonly class CollectionScopedUrlBuilder implements CollectionScopedUrlBuilderInterface {
  public function build(string $mediaId, string $fileName, string $collectionId): string {
    $extension = pathinfo($fileName, PATHINFO_EXTENSION);

    return "/api/media/collection/{$collectionId}/items/{$mediaId}.{$extension}";
  }
}
