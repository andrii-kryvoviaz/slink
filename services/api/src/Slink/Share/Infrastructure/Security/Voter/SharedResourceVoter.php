<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\Security\Voter;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Resource;
use Slink\Share\Application\Service\ShareAccessGuard;
use Slink\Share\Domain\Enum\ShareableType;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

#[AutoconfigureTag('security.voter', ['priority' => -10])]
final class SharedResourceVoter extends Voter {
  /**
   * @param iterable<ShareableMetaProviderInterface> $providers
   */
  public function __construct(
    #[AutowireIterator(ShareableMetaProviderInterface::class)]
    private readonly iterable $providers,
    private readonly ShareRepositoryInterface $shareRepository,
    private readonly ShareAccessGuard $accessGuard,
    private readonly AccessDecisionManagerInterface $decisionManager,
  ) {}

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    if (!$attribute instanceof ResourceAccess) {
      return false;
    }

    return $subject instanceof Resource || $subject instanceof ShareAccessContext;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof Resource && !$subject instanceof ShareAccessContext) {
      return false;
    }

    $resource = $subject->resource();
    $provider = $this->providerFor($resource);

    if ($provider === null || $attribute !== $provider->grants()) {
      return false;
    }

    if (!$this->decisionManager->decide($token, [$provider->guestGate()], $resource)) {
      return false;
    }

    $share = $this->shareFor($attribute, $subject, $resource, $provider->supports());

    if ($share === null) {
      return false;
    }

    return $this->accessGuard->allows($share);
  }

  private function providerFor(Resource $resource): ?ShareableMetaProviderInterface {
    $type = ShareableType::tryFrom($resource->type()->value);

    if ($type === null) {
      return null;
    }

    foreach ($this->providers as $provider) {
      if ($provider->supports() === $type) {
        return $provider;
      }
    }

    return null;
  }

  private function shareFor(mixed $attribute, mixed $subject, Resource $resource, ShareableType $type): ?ShareView {
    if ($subject instanceof ShareAccessContext) {
      return $this->fileShare($subject->targetPath, $resource);
    }

    if ($attribute === ResourceAccess::View) {
      return $this->shareRepository->findByShareable($resource->id()->toString(), $type);
    }

    return null;
  }

  private function fileShare(TargetPath $targetPath, Resource $resource): ?ShareView {
    $share = $this->shareRepository->findByTargetPath($targetPath);

    if ($share === null || $share->getShareableId() !== $resource->id()->toString()) {
      return null;
    }

    return $share;
  }
}
