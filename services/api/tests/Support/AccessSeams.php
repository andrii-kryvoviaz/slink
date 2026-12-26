<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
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
  protected const array ATTRIBUTES = ['View', 'Detail', 'Original', 'Edit', 'Delete', 'Tag', 'ManageItems', 'Moderate'];

  protected const array VOTERS = [
    'OwnerVoter' => 'Resource',
    'UnownedVoter' => 'Resource',
    'ModeratorVoter' => 'Resource',
    'ExploreVoter' => 'Resource',
    'SharedResourceVoter' => 'Share',
    'CollectionItemVoter' => 'Collection',
  ];

  /**
   * @return class-string
   */
  protected static function classIn(string $module, string $name): string {
    $root = \dirname(__DIR__, 2) . '/src/Slink/' . $module;
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

    /** @var \SplFileInfo $file */
    foreach ($files as $file) {
      if ($file->getFilename() !== $name . '.php') {
        continue;
      }

      $path = \substr($file->getPathname(), \strlen($root) + 1, -4);
      $class = 'Slink\\' . $module . '\\' . \str_replace('/', '\\', $path);

      if (\class_exists($class)) {
        return $class;
      }
    }

    self::fail(\sprintf('Slink\\%s declares no %s', $module, $name));
  }

  protected static function attribute(string $case): mixed {
    return \constant(self::classIn('Resource', 'ResourceAccess') . '::' . $case);
  }

  protected static function context(Resource $resource, string $targetPath = '', ?string $collectionId = null): object {
    if ($collectionId !== null) {
      return new ItemAccessContext($resource, ID::fromString($collectionId));
    }

    \parse_str((string) \parse_url($targetPath, PHP_URL_QUERY), $query);

    return new ShareAccessContext(
      $resource,
      new Variant(
        width: \filter_var($query['width'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
        height: \filter_var($query['height'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
        crop: \filter_var($query['crop'] ?? null, FILTER_VALIDATE_BOOL),
        filter: \is_string($query['filter'] ?? null) ? $query['filter'] : null,
        extension: \pathinfo((string) \parse_url($targetPath, PHP_URL_PATH), PATHINFO_EXTENSION),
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
