<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Collection->value)]
final readonly class CollectionShareableMetaProvider implements ShareableMetaProviderInterface {
  public function prefix(): string {
    return 'c';
  }

  public function targetPath(string $id): TargetPath {
    return TargetPath::fromString('/collection/' . $id);
  }

  public function autoPublish(): bool {
    return true;
  }

  public function guestGate(): string {
    return GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED;
  }

  public function grants(): ResourceAccess {
    return ResourceAccess::View;
  }
}
