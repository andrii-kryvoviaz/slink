<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Media\Domain\Format\Animatable;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Service\MediaInspectorInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(MediaInspectorInterface::class)]
final readonly class MediaInspector implements MediaInspectorInterface {
  public function __construct(
    private ImageInspectorInterface $inspector,
    private StorageInterface $storage,
  ) {
  }

  public function isAnimated(Key $key, Format $format): bool {
    if (!$format->is(Animatable::class)) {
      return false;
    }

    $content = $this->storage->images()->read($key);

    if ($content === null || $content === '') {
      return false;
    }

    return $this->inspector->getAnimatedImageInfo($content)->isAnimated();
  }
}
