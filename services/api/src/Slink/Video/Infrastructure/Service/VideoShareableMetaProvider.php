<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Service;

use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Service\PlayableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Video->value)]
final readonly class VideoShareableMetaProvider implements PlayableMetaProviderInterface {
  public function prefix(): string {
    return 'v';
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

  public function plays(string $extension): bool {
    return VideoFormat::tryFrom($extension) !== null;
  }

  public function previews(string $extension): bool {
    return ImageFormat::resizable($extension) !== null;
  }

  public function reveals(): ResourceAccess {
    return ResourceAccess::Detail;
  }
}
