<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Boot\Step;

use Slink\Shared\Application\Boot\BootCategory;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootResult;
use Slink\Shared\Application\Boot\BootStepInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 110)]
final readonly class DeprecatedEnvStep implements BootStepInterface {
  private const array RENAMED = [
    'IMAGE_MAX_SIZE' => 'MEDIA_MAX_SIZE',
    'IMAGE_CHUNK_SIZE' => 'MEDIA_CHUNK_SIZE',
    'IMAGE_ALLOWED_FORMATS' => 'MEDIA_ALLOWED_FORMATS',
    'IMAGE_ALLOW_ONLY_PUBLIC_IMAGES' => 'MEDIA_ALLOW_ONLY_PUBLIC_MEDIA',
    'IMAGE_ENABLE_DEDUPLICATION' => 'MEDIA_ENABLE_DEDUPLICATION',
    'IMAGE_ENABLE_LICENSING' => 'MEDIA_ENABLE_LICENSING',
    'IMAGE_ALLOW_GUEST_UPLOADS' => 'MEDIA_ALLOW_GUEST_UPLOADS',
  ];

  public function label(): string {
    return 'deprecated env';
  }

  public function category(): BootCategory {
    return BootCategory::Boot;
  }

  public function run(BootContext $context): BootResult {
    $warnings = [];

    foreach (self::RENAMED as $old => $new) {
      if ($this->isSet($old)) {
        $warnings[] = sprintf('%s is deprecated in favour of %s', $old, $new);
      }
    }

    if ($warnings === []) {
      return BootResult::skipped();
    }

    return BootResult::warn(implode('; ', $warnings));
  }

  private function isSet(string $name): bool {
    return getenv($name) !== false || isset($_ENV[$name]) || isset($_SERVER[$name]);
  }
}
