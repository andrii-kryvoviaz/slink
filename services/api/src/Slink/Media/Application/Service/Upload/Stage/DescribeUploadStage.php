<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Media\Domain\Exception\UndeterminableExtensionException;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Contracts\Service\ServiceProviderInterface;

#[AsTaggedItem(priority: UploadPhase::Describe->value)]
final readonly class DescribeUploadStage implements UploadStageInterface {
  /**
   * @param ServiceProviderInterface<MediaAnalyzerInterface> $analyzers
   */
  public function __construct(
    #[AutowireLocator(MediaAnalyzerInterface::class)]
    private ServiceProviderInterface $analyzers,
  ) {
  }

  public function appliesTo(UploadContext $context): bool {
    return true;
  }

  public function process(UploadContext $context): UploadContext {
    $file = $context->file();
    $format = $context->format();
    $mimeType = $format->mimeTypes()[0];
    $extension = MimeTypes::getDefault()->getExtensions($mimeType)[0] ?? null;

    if ($extension === null || $file->guessExtension() === null) {
      throw new UndeterminableExtensionException();
    }

    $key = Key::of((string) $context->id(), $extension);
    $checksum = $context->checksum() ?? Checksum::ofFile($file->getPathname());

    return $context->withDescribed($key, new MediaMetadata(
      $file->getSize(),
      $mimeType,
      $this->analyzers->get($format::class)->analyze($file, $format),
      $checksum->toString(),
    ));
  }
}
