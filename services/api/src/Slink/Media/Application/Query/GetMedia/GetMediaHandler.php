<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMedia;

use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;

final readonly class GetMediaHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private Processor $processor,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @return array<string, mixed>
   * @throws NotFoundException
   */
  public function __invoke(GetMediaQuery $query, ?string $userId = null): array {
    $media = $this->find($query->getId());

    if ($media === null || !$this->access->isGranted(ResourceAccess::Detail, $media->resource())) {
      $this->refuse($userId);
    }

    $id = $media->aggregateRootId()->toString();
    $options = new Options(viewerUserId: $userId, detailed: true);

    return $this->processor->resources([$id], $options)[$id] ?? throw new NotFoundException();
  }

  private function find(string $id): ?Media {
    try {
      return $this->mediaStore->get(ID::fromString($id));
    } catch (NotFoundException) {
      return null;
    }
  }

  /**
   * @throws NotFoundException
   * @throws InsufficientAuthenticationException
   */
  private function refuse(?string $userId): never {
    if ($userId === null && !$this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED)) {
      throw new InsufficientAuthenticationException();
    }

    throw new NotFoundException();
  }
}
