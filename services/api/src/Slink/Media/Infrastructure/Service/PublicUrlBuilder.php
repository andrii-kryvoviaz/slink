<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Service;

use Slink\Media\Domain\Service\PublicUrlBuilderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(PublicUrlBuilderInterface::class)]
final readonly class PublicUrlBuilder implements PublicUrlBuilderInterface {
  public function build(string $mediaId, string $fileName): string {
    $extension = pathinfo($fileName, PATHINFO_EXTENSION);

    return "/api/media/public/{$mediaId}.{$extension}";
  }

  public function thumbnail(string $mediaId): string {
    return "/api/media/public/{$mediaId}/thumbnail";
  }
}
