<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\Service;

use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Service\UrlSignatureInterface;

final readonly class ShareUrlBuilder implements ShareUrlBuilderInterface {
  public function __construct(
    private UrlSignatureInterface $signatureService,
  ) {
  }

  public function buildTargetPath(string $imageId, string $fileName, Variant $variant): TargetPath {
    $targetFileName = $this->applyFormat($fileName, $variant->extension);
    $params = $variant->parameters();
    $url = "/media/{$targetFileName}";

    if (empty($params)) {
      return TargetPath::fromString($url);
    }

    $signature = $this->signatureService->sign($imageId, $params);
    $queryParams = [...$params, 's' => $signature];

    return TargetPath::fromString("{$url}?" . http_build_query($queryParams));
  }

  private function applyFormat(string $fileName, ?string $format): string {
    if (!$format || $format === 'original') {
      return $fileName;
    }

    $baseName = pathinfo($fileName, PATHINFO_FILENAME);

    return "{$baseName}.{$format}";
  }
}
