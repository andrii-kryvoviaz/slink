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
      'Media already exists: %s',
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
    return 'duplicate_media';
  }

  /**
   * Additional data for frontend custom component rendering
   * @return array<string, mixed>
   */
  public function toPayload(): array {
    return [
      'id' => $this->mediaId,
      'uploadedAt' => $this->uploadedAt,
      'url' => "/info/{$this->mediaId}",
    ];
  }
}