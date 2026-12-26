<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Security\Voter;

use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Resource;
use Slink\Share\Application\Service\ShareAccessGuard;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

#[AutoconfigureTag('security.voter', ['priority' => -10])]
final class CollectionItemVoter extends Voter {
  public function __construct(
    private readonly ContentRepositoryInterface $items,
    private readonly CollectionRepositoryInterface $collectionRepository,
    private readonly AccessDecisionManagerInterface $decisionManager,
    private readonly ShareAccessGuard $accessGuard,
  ) {}

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    if ($attribute !== ResourceAccess::View) {
      return false;
    }

    return $subject instanceof Resource || $subject instanceof ItemAccessContext;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof Resource && !$subject instanceof ItemAccessContext) {
      return false;
    }

    return $this->accessGuard->any(\array_map(
      fn (string $collectionId): \Closure => fn (): bool => $this->viewsThrough($collectionId, $token),
      $this->collectionIdsOf($subject),
    ));
  }

  /**
   * @return array<string>
   */
  private function collectionIdsOf(Resource|ItemAccessContext $subject): array {
    $resource = $subject->resource();
    $ownerId = $resource->ownerId();

    if ($ownerId === null) {
      return [];
    }

    $memberOf = $this->items->getCollectionIdsAddedBy($resource->id()->toString(), $ownerId->toString());

    if ($subject instanceof Resource) {
      return $memberOf;
    }

    return \array_intersect($memberOf, [$subject->collectionId->toString()]);
  }

  private function viewsThrough(string $collectionId, TokenInterface $token): bool {
    $collection = $this->collectionRepository->findById($collectionId);

    if ($collection === null) {
      return false;
    }

    return $this->decisionManager->decide($token, [ResourceAccess::View], $collection->resource());
  }
}
