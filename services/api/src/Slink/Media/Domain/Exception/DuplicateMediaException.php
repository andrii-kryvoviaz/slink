<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\SpecificationException;

final class DuplicateMediaException extends SpecificationException {
  private string $mediaId;
  private string $uploadedAt;

  public function __construct(
    MediaView $existing
  ) {
    $this->mediaId = $existing->getUuid();
    $this->uploadedAt = $existing->getResource()->getCreatedAt()->format('c'); // ISO 8601 format
    
    $message = sprintf(
      'Image already exists: %s',
      $this->mediaId
    );
    
    parent::__construct($message);
  }

  public function getMediaId(): string {
    return $this->mediaId;
  }

  public function getUploadedAt(): string {
    return $this->uploadedAt;
  }

  public function getProperty(): string {
    return 'duplicate_image';
  }

  /**
   * Additional data for frontend custom component rendering
   * @return array<string, mixed>
   */
  public function toPayload(): array {
    return [
      'imageId' => $this->mediaId,
      'uploadedAt' => $this->uploadedAt,
      'existingImageUrl' => "/info/{$this->mediaId}",
    ];
  }
}