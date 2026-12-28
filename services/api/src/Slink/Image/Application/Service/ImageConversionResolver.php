<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageConversionResolverInterface;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Media\Domain\Format\Animatable;
use Slink\Media\Domain\Format\Convertible;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Resizable;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\HttpFoundation\File\File;

#[AsAlias(ImageConversionResolverInterface::class)]
final readonly class ImageConversionResolver implements ImageConversionResolverInterface {
  private const ImageFormat DEFAULT_FORMAT = ImageFormat::JPEG;

  public function __construct(
    private ImageInspectorInterface $inspector,
    /** @var ConfigurationProviderInterface<SettingsService> */
    private ConfigurationProviderInterface $configurationProvider
  ) {
  }

  public function converts(File $file, Format $format): bool {
    return $format->is(Convertible::class) || $this->shouldForceConversion($file, $format);
  }

  public function target(): ImageFormat {
    if ($this->configurationProvider->get('image.forceFormatConversion')) {
      $format = $this->configurationProvider->get('image.targetFormat');
      return $format ? ImageFormat::target($format) : self::DEFAULT_FORMAT;
    }

    return self::DEFAULT_FORMAT;
  }

  private function shouldForceConversion(File $file, Format $format): bool {
    if (!$this->configurationProvider->get('image.forceFormatConversion')) {
      return false;
    }

    if (!$format->is(Resizable::class)) {
      return false;
    }

    if ($this->isAnimatedImage($file, $format) && !$this->configurationProvider->get('image.convertAnimatedImages')) {
      return false;
    }

    return true;
  }

  private function isAnimatedImage(File $file, Format $format): bool {
    if (!$format->is(Animatable::class)) {
      return false;
    }

    $content = @file_get_contents($file->getPathname());
    if ($content === false) {
      return false;
    }

    return $this->inspector->getAnimatedImageInfo($content)->isAnimated();
  }
}
