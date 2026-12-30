<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UploadMedia;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPipeline;
use Slink\Media\Application\Service\Workspace;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

final readonly class UploadMediaHandler implements CommandHandlerInterface {
  public function __construct(
    private UploadPipeline $pipeline,
    private KnownFormats $formats,
  ) {
  }

  /**
   * @throws DateTimeException
   * @throws TagAccessDeniedException
   * @throws UnsupportedMediaTypeException
   */
  public function __invoke(UploadMediaCommand $command, ?string $userId = null): UploadMediaResult {
    $file = $command->getFile();
    $format = $this->formats->ofMime($file->getMimeType());

    return Workspace::within(function (string $workspace) use ($command, $userId, $file, $format): UploadMediaResult {
      $copy = $workspace . '/' . $file->getBasename();
      new Filesystem()->copy($file->getPathname(), $copy);

      $context = $this->pipeline->run(new UploadContext(
        id: $command->getId(),
        userId: $userId !== null ? ID::fromString($userId) : null,
        requestedPublic: $command->isPublic(),
        description: $command->getDescription(),
        tagIds: $command->getTagIds(),
        collectionIds: $command->getCollectionIds(),
        file: new File($copy),
        format: $format,
      ));

      return new UploadMediaResult($context->key()->toString(), $context->preview());
    });
  }
}
