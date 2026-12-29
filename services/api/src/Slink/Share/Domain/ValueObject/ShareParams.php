<?php

declare(strict_types=1);

namespace Slink\Share\Domain\ValueObject;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ShareParams extends AbstractValueObject {
  private function __construct(
    private ID $resourceId,
    private ?TargetPath $targetPath,
  ) {}

  public static function fromShareable(ID $resourceId): self {
    return new self($resourceId, null);
  }

  public static function withTargetPath(ID $resourceId, TargetPath $targetPath): self {
    return new self($resourceId, $targetPath);
  }

  public function getResourceId(): ID {
    return $this->resourceId;
  }

  public function getTargetPath(): ?TargetPath {
    return $this->targetPath;
  }
}
