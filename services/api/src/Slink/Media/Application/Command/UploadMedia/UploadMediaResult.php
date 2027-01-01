<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UploadMedia;

final readonly class UploadMediaResult {
  public function __construct(
    private string $fileName,
    private string $previewName,
  ) {
  }

  public function getFileName(): string {
    return $this->fileName;
  }

  public function getPreviewName(): string {
    return $this->previewName;
  }
}
