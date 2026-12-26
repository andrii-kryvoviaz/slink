<?php

declare(strict_types=1);

namespace Slink\Comment\Infrastructure\Security\Voter;

use Slink\Comment\Domain\ValueObject\CommentTopic;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Domain\Enum\TopicAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class CommentTopicVoter extends Voter {
  public function __construct(
    private readonly ResourceRepositoryInterface $resources,
    private readonly AuthorizationCheckerInterface $access,
  ) {}

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute === TopicAccess::Subscribe->value && $subject instanceof CommentTopic;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof CommentTopic) {
      return false;
    }

    $resource = $this->resources->findById($subject->getResourceId()->toString());

    if ($resource === null) {
      return false;
    }

    return $this->access->isGranted(ResourceAccess::View, $resource->toResource());
  }
}
