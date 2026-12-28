<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload;

use PHPUnit\Framework\MockObject\Exception;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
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
    Format $format = ImageFormat::JPEG,
  ): UploadContext {
    return new UploadContext(
      id: $id ?? ID::generate(),
      userId: $userId,
      requestedPublic: $requestedPublic,
      description: $description,
      tagIds: $tagIds,
      collectionIds: $collectionIds,
      file: $file,
      format: $format,
    );
  }

  /**
   * @throws Exception
   */
  private function contextWithFile(File $file, Format $format = ImageFormat::JPEG): UploadContext {
    return $this->uploadContext($file, format: $format);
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
  private function contextWithStripExifMetadata(
    File $file,
    bool $stripExifMetadata,
    Format $format = ImageFormat::JPEG,
  ): UploadContext {
    return $this->uploadContext($file, format: $format)->withStripExifMetadata($stripExifMetadata);
  }
}
