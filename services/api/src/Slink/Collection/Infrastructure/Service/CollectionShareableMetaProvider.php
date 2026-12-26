<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;

final readonly class CollectionShareableMetaProvider implements ShareableMetaProviderInterface {
  public function __construct(
    private ResourceAdapterLocator $adapters,
  ) {}

  public function supports(): ResourceType {
    return ResourceType::Collection;
  }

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

  public function resolve(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $meta = [];
    foreach ($this->adapters->get(ResourceType::Collection)->resolve($ids) as $id => $card) {
      $meta[$id] = [
        'id' => $id,
        'name' => $card['title'],
        'previewUrl' => $card['cover'],
      ];
    }

    return $meta;
  }
}
