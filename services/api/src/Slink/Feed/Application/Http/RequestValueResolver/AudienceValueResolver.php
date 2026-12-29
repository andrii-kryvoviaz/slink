<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Http\RequestValueResolver;

use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final readonly class AudienceValueResolver implements ValueResolverInterface {
  public function __construct(
    private Security $security,
  ) {
  }

  /**
   * @return iterable<Audience>
   */
  public function resolve(Request $request, ArgumentMetadata $argument): iterable {
    if ($argument->getType() !== Audience::class) {
      return [];
    }

    $user = $this->security->getUser();

    if ($user instanceof UserInterface) {
      return [Audience::member(ID::fromString($user->getIdentifier()))];
    }

    return [Audience::guest($this->security->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED))];
  }
}
