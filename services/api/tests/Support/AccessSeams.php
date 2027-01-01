<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Image\Domain\ValueObject\Transformation;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

trait AccessSeams {
  protected static function context(Resource $resource, string $targetPath = '', ?string $collectionId = null): ItemAccessContext|ShareAccessContext {
    if ($collectionId !== null) {
      return new ItemAccessContext($resource, ID::fromString($collectionId));
    }

    \parse_str((string) \parse_url($targetPath, PHP_URL_QUERY), $query);

    return new ShareAccessContext(
      $resource,
      new Variant(
        \pathinfo((string) \parse_url($targetPath, PHP_URL_PATH), PATHINFO_EXTENSION),
        Transformation::fromQuery($query)->parameters(),
      ),
      \is_string($query['s'] ?? null) ? $query['s'] : null,
    );
  }

  protected function accessOf(string $ownerId, ResourceAccess $right): AuthorizationCheckerInterface {
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute, mixed $subject): bool => $attribute === $right
        && $subject instanceof Resource
        && $subject->isOwnedBy(ID::fromString($ownerId)),
    );

    return $access;
  }

  protected static function resourceFor(ResourceType $type, ?ID $ownerId): Resource {
    return Resource::create(ID::generate(), $type, $ownerId, DateTime::fromString('2021-02-03 04:05:06'));
  }

  /**
   * @param list<string> $roles
   */
  protected static function tokenFor(?string $userId, array $roles = ['ROLE_USER']): TokenInterface {
    if ($userId === null) {
      return new NullToken();
    }

    return new UsernamePasswordToken(new InMemoryUser($userId, null, $roles), 'api', $roles);
  }
}
