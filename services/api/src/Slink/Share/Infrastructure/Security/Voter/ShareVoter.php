<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\Security\Voter;

use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Share;
use Slink\Shared\Application\Security\Viewer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ShareVoter extends Voter {
  public function __construct(
    private readonly ResourceRepositoryInterface $resources,
  ) {}

  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute === ShareAccess::Edit && $subject instanceof Share;
  }

  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof Share) {
      return false;
    }

    return Viewer::fromToken($token)->owns($this->resources->findById($subject->getResourceId()->toString()));
  }
}
