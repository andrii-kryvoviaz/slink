<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload;

use PHPUnit\Framework\MockObject\Exception;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\ValueObject\UserPreferences;
use Symfony\Component\HttpFoundation\File\File;

trait UploadContextFactoryTrait {
  /**
   * @param array<string> $tagIds
   * @param array<string> $collectionIds
   */
  private function uploadContext(
    File $file,
    ?ID $userId = null,
    bool $requestedPublic = false,
    string $description = '',
    array $tagIds = [],
    array $collectionIds = [],
    ?ID $id = null,
    ResourceType $type = ResourceType::Image,
  ): UploadContext {
    return new UploadContext(
      id: $id ?? ID::generate(),
      type: $type,
      userId: $userId,
      requestedPublic: $requestedPublic,
      description: $description,
      tagIds: $tagIds,
      collectionIds: $collectionIds,
      file: $file,
    );
  }

  /**
   * @throws Exception
   */
  private function contextWithFile(File $file): UploadContext {
    return $this->uploadContext($file);
  }

  /**
   * @throws Exception
   */
  private function contextWithPreferences(File $file, UserPreferences $preferences): UploadContext {
    return $this->uploadContext($file)->withPreferences($preferences);
  }

  /**
   * @throws Exception
   */
  private function contextWithStripExifMetadata(File $file, bool $stripExifMetadata): UploadContext {
    return $this->uploadContext($file)->withStripExifMetadata($stripExifMetadata);
  }
}
