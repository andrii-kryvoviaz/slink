<?php

declare(strict_types=1);

namespace Slink\Share\Application\Query\GetExternalUploadResponse;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetExternalUploadResponseQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $mediaId,
    private string $fileName,
    private string $userId,
    private ?string $previewName = null,
  ) {}

  public function getMediaId(): string {
    return $this->mediaId;
  }

  public function getFileName(): string {
    return $this->fileName;
  }

  public function getPreviewName(): string {
    return $this->previewName ?? $this->fileName;
  }

  public function getUserId(): string {
    return $this->userId;
  }
}
