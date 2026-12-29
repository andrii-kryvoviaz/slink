<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\Security\Voter;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Resource;
use Slink\Share\Application\Service\ShareAccessGuard;
use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Application\Service\ShareMatcher;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

#[AutoconfigureTag('security.voter', ['priority' => -10])]
final class SharedResourceVoter extends Voter {
  public function __construct(
    private readonly ShareAdapterLocator $adapters,
    private readonly ShareRepositoryInterface $shareRepository,
    private readonly ShareAccessGuard $accessGuard,
    private readonly ShareMatcher $shareMatcher,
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
    $provider = $this->adapters->find($resource->type());

    if ($provider === null || $attribute !== $provider->grants()) {
      return false;
    }

    if (!$this->decisionManager->decide($token, [$provider->guestGate()], $resource)) {
      return false;
    }

    if ($subject instanceof ShareAccessContext) {
      return $this->shareMatcher->allows($resource->id()->toString(), $subject->variant, $subject->signature);
    }

    if ($attribute !== ResourceAccess::View) {
      return false;
    }

    $share = $this->shareRepository->findByShareable($resource->id()->toString());

    if ($share === null) {
      return false;
    }

    return $this->accessGuard->allows($share);
  }
}
