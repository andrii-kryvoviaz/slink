<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\AccessSeams;

abstract class AccessTestCase extends HttpTestCase {
  use AccessSeams;

  protected string $ownerId = '';
  protected string $nonOwnerId = '';
  protected string $adminId = '';
  protected string $ownerToken = '';
  protected string $nonOwnerToken = '';

  protected function bootActors(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);

    $this->ownerId = $this->createUser('access-owner@local.test', 'accessowner', self::PASSWORD);
    $this->nonOwnerId = $this->createUser('access-non-owner@local.test', 'accessnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('accessowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('accessnonowner', self::PASSWORD);
  }

  protected function bootAdministrator(): string {
    $this->adminId = $this->createUser('access-admin@local.test', 'accessadmin', self::PASSWORD);
    $this->grantAdmin($this->adminId);

    return $this->login('accessadmin', self::PASSWORD);
  }

  protected function imageResource(string $imageId): Resource {
    $this->forgetLoadedRows();

    /** @var MediaRepositoryInterface $images */
    $images = static::getContainer()->get(MediaRepositoryInterface::class);

    return $images->oneById($imageId)->resource();
  }

  protected function collectionResource(string $collectionId): Resource {
    $this->forgetLoadedRows();

    /** @var CollectionRepositoryInterface $collections */
    $collections = static::getContainer()->get(CollectionRepositoryInterface::class);

    return $collections->oneById($collectionId)->resource();
  }

  protected function forgetLoadedRows(): void {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();
  }

  protected function removeOwner(string $resourceId): void {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->getConnection()->executeStatement(
      'UPDATE resource SET user_id = NULL WHERE uuid = :id',
      ['id' => $resourceId],
    );
    $entityManager->clear();
  }

  protected function collectionWith(string ...$imageIds): string {
    $collectionId = $this->createCollection($this->ownerToken);

    foreach ($imageIds as $imageId) {
      $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
    }

    return $collectionId;
  }

  protected function publishedCollectionShare(string $collectionId): string {
    $shareId = $this->createCollectionShare($this->ownerToken, $collectionId);
    $this->publishShare($this->ownerToken, $shareId);

    return $shareId;
  }

  protected function sharedCollectionWith(string ...$imageIds): string {
    $collectionId = $this->collectionWith(...$imageIds);
    $this->publishedCollectionShare($collectionId);

    return $collectionId;
  }

  /**
   * @return array{0: string, 1: string}
   */
  protected function imageShare(string $imageId, string $query = ''): array {
    $this->forgetLoadedRows();
    self::assertSame(201, $this->apiRequest('POST', \sprintf('/api/media/%s/shares%s', $imageId, $query), $this->ownerToken));
    $shareId = $this->extractId((string) $this->client->getResponse()->getContent());
    $this->forgetLoadedRows();

    /** @var ShareRepositoryInterface $shares */
    $shares = static::getContainer()->get(ShareRepositoryInterface::class);
    $share = $shares->findById($shareId);
    self::assertNotNull($share);

    return [$shareId, $share->getTargetPath()];
  }

  /**
   * @return array{0: string, 1: string}
   */
  protected function publishedImageShare(string $imageId, string $query = ''): array {
    [$shareId, $targetPath] = $this->imageShare($imageId, $query);
    $this->publishShare($this->ownerToken, $shareId);

    return [$shareId, $targetPath];
  }

  protected function lockedCollectionShare(string $collectionId): string {
    $shareId = $this->publishedCollectionShare($collectionId);
    $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);

    return $shareId;
  }

  protected function userId(string $actor): ?string {
    return match ($actor) {
      'owner' => $this->ownerId,
      'nonOwner' => $this->nonOwnerId,
      'admin' => $this->adminId,
      'guest' => null,
      default => throw new \LogicException(\sprintf('Unknown actor "%s".', $actor)),
    };
  }

  private function actAs(string $actor): TokenInterface {
    $this->forgetLoadedRows();
    $roles = ['ROLE_USER'];

    if ($actor === 'admin') {
      $roles[] = 'ROLE_ADMIN';
    }

    $token = self::tokenFor($this->userId($actor), $roles);

    /** @var TokenStorageInterface $storage */
    $storage = static::getContainer()->get(TokenStorageInterface::class);
    $storage->setToken($token);

    return $token;
  }

  /**
   * @param class-string<VoterInterface> $name
   */
  protected function vote(string $name, string $actor, ResourceAccess|string $attribute, object $subject): int {
    $voter = static::getContainer()->get($name);
    self::assertInstanceOf(VoterInterface::class, $voter);

    return $voter->vote($this->actAs($actor), $subject, [$attribute]);
  }

  /**
   * @param class-string<VoterInterface> $voter
   * @return list<ResourceAccess>
   */
  protected function grantedBy(string $voter, string $actor, HasResource $subject): array {
    return \array_values(\array_filter(
      ResourceAccess::cases(),
      fn (ResourceAccess $case): bool => $this->vote($voter, $actor, $case, $subject) === VoterInterface::ACCESS_GRANTED,
    ));
  }

  protected function decide(string $actor, ResourceAccess|FeedAccess $attribute, HasResource|FeedAccessContext $subject): bool {
    $this->actAs($actor);

    /** @var AuthorizationCheckerInterface $access */
    $access = static::getContainer()->get(AuthorizationCheckerInterface::class);

    return $access->isGranted($attribute, $subject);
  }

  protected function may(string $actor, ResourceAccess $case, HasResource $subject): bool {
    return $this->decide($actor, $case, $subject);
  }
}
