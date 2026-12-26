<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Service;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Image->value)]
final readonly class MediaShareableMetaProvider implements ShareableMetaProviderInterface {
  public function prefix(): string {
    return 'i';
  }

  public function targetPath(string $id): TargetPath {
    return TargetPath::fromString('/media/' . $id);
  }

  public function autoPublish(): bool {
    return false;
  }

  public function guestGate(): string {
    return GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED;
  }

  public function grants(): ResourceAccess {
    return ResourceAccess::Original;
  }
}
