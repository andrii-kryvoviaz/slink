<?php

declare(strict_types=1);

namespace Slink\Image\Application\Command\UploadImage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPipeline;
use Slink\Image\Domain\Exception\DuplicateImageException;
use Slink\Media\Domain\Enum\MediaFormat;
use Slink\Media\Domain\Exception\UnauthorizedTagAccessException;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

final readonly class UploadImageHandler implements CommandHandlerInterface {
  private const string WORKSPACE = 'slink_upload_';

  public function __construct(
    private UploadPipeline $pipeline,
  ) {
  }

  /**
   * @throws DateTimeException
   * @throws DuplicateImageException
   * @throws UnauthorizedTagAccessException
   * @throws UnsupportedMediaTypeException
   */
  public function __invoke(UploadImageCommand $command, ?string $userId = null): UploadImageResult {
    $file = $command->getImageFile();
    $format = MediaFormat::fromMimeType($file->getMimeType())
      ?? throw new UnsupportedMediaTypeException($file->getMimeType());

    $workspace = \sprintf('%s/%s%s', \sys_get_temp_dir(), self::WORKSPACE, ID::generate());
    $copy = $workspace . '/' . $file->getBasename();
    $filesystem = new Filesystem();

    try {
      $filesystem->mkdir($workspace, 0700);
      $filesystem->copy($file->getPathname(), $copy);

      $context = $this->pipeline->run(new UploadContext(
        id: $command->getId(),
        type: $format->mediaType(),
        userId: $userId !== null ? ID::fromString($userId) : null,
        requestedPublic: $command->isPublic(),
        description: $command->getDescription(),
        tagIds: $command->getTagIds(),
        collectionIds: $command->getCollectionIds(),
        file: new File($copy),
      ));

      return new UploadImageResult($context->key()->toString());
    } finally {
      $filesystem->remove($workspace);
    }
  }
}
