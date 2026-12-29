<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\Security\Voter;

use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Share;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ShareUnlockVoter extends Voter {
  public function __construct(
    private readonly ShareAdapterLocator $adapters,
    private readonly AccessDecisionManagerInterface $decisionManager,
  ) {}

  protected function supports(mixed $attribute, mixed $subject): bool {
    if ($attribute !== ShareAccess::Unlock) {
      return false;
    }

    return $subject instanceof ShareView || $subject instanceof Share;
  }

  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if ($token->getUser() !== null) {
      return true;
    }

    $adapter = $this->adapters->find($subject->getResourceType());

    if ($adapter === null) {
      return false;
    }

    return $this->decisionManager->decide($token, [$adapter->guestGate()]);
  }
}
