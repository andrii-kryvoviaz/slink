<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;

final readonly class VideoShareAdapter implements ShareableMetaProviderInterface {
  #[\Override]
  public function prefix(): string {
    return 'v';
  }

  #[\Override]
  public function targetPath(string $id): TargetPath {
    return TargetPath::fromString('/video/' . $id);
  }

  #[\Override]
  public function autoPublish(): bool {
    return true;
  }

  #[\Override]
  public function guestGate(): string {
    return GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED;
  }

  #[\Override]
  public function grants(): ResourceAccess {
    return ResourceAccess::View;
  }
}
