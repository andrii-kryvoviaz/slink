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

final readonly class UploadImageHandler implements CommandHandlerInterface {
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

    $context = $this->pipeline->run(new UploadContext(
      id: $command->getId(),
      type: $format->mediaType(),
      userId: $userId !== null ? ID::fromString($userId) : null,
      requestedPublic: $command->isPublic(),
      description: $command->getDescription(),
      tagIds: $command->getTagIds(),
      collectionIds: $command->getCollectionIds(),
      file: $file,
    ));

    return new UploadImageResult($context->key()->toString());
  }
}
