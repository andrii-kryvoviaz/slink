<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Infrastructure\Service\Visibility;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

interface Note extends Commentable, Bookmarkable {}

interface Album extends Shareable {}

#[Group('sc-1219')]
final class CapabilityTypeTest extends HttpTestCase {
  use DispatchesFeatures;
  use DrivesContracts;

  private const string ID = '7b1f4a52-9c3e-4d6a-8f10-2e5b7c9d1a34';

  private string $ownerId = '';
  private string $nonOwnerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private Resource $resource;

  /**
   * @param class-string<HasResource> $declared
   */
  private function plug(string $declared): void {
    $subject = $this->createStub($declared);
    $subject->method('resource')->willReturnCallback(fn (): Resource => $this->resource);

    $adapter = $this->createStub(ResourceAdapterInterface::class);
    $adapter->method('resourceClass')->willReturn($subject::class);
    $adapter->method('load')->willReturn($subject);

    static::getContainer()->set(ResourceAdapterLocator::class, new ResourceAdapterLocator(
      new ServiceLocator([ResourceType::Video->value => static fn (): ResourceAdapterInterface => $adapter]),
    ));

    $visibility = $this->createStub(VisibilityInterface::class);
    $visibility->method('isPublic')->willReturn(true);
    static::getContainer()->set(Visibility::class, $visibility);

    $this->setAccessSettings([]);
    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->nonOwnerId = $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
    $this->resource = Resource::create(ID::fromString(self::ID), ResourceType::Video, ID::fromString($this->ownerId), DateTime::now());

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->getConnection()->insert('resource', [
      'uuid' => self::ID,
      'type' => ResourceType::Video->value,
      'user_id' => $this->ownerId,
      'views' => 0,
      'created_at' => '2025-01-01 00:00:00',
    ]);
  }

  private function path(string $suffix, string $type = 'media'): string {
    return \sprintf('/api/%s/%s/%s', $type, self::ID, $suffix);
  }

  #[Test]
  public function aTypeDeclaringTheCapabilitiesTakesCommentsAndBookmarks(): void {
    $this->plug(Note::class);

    self::assertSame(201, $this->sendJson('POST', $this->path('comments'), $this->ownerToken, ['content' => 'note comment']));
    self::assertSame(['note comment'], \array_column($this->rows($this->path('comments'), $this->ownerToken), 'text'));
    self::assertSame(201, $this->sendJson('POST', $this->path('bookmark'), $this->nonOwnerToken), (string) $this->client->getResponse()->getContent());
    self::assertSame(1, $this->countRowsByColumn('comment', 'resource_id', self::ID));
    self::assertSame(1, $this->countRowsByColumn('bookmark', 'resource_id', self::ID));

    self::assertSame(200, $this->sendJson('DELETE', $this->path('bookmark'), $this->nonOwnerToken));
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', self::ID));
  }

  #[Test]
  public function aTypeOfTheMediaPathIsNotFoundUnderCollections(): void {
    $this->plug(Note::class);

    self::assertSame(200, $this->sendJson('GET', $this->path('comments'), $this->ownerToken));
    self::assertSame(404, $this->sendJson('GET', $this->path('comments', 'collections'), $this->ownerToken));
  }

  #[Test]
  public function aTypeDeclaringNeitherCapabilityIsNotFound(): void {
    $this->plug(Album::class);

    self::assertSame(404, $this->sendJson('GET', $this->path('comments'), $this->ownerToken));
    self::assertSame(404, $this->sendJson('POST', $this->path('comments'), $this->ownerToken, ['content' => 'refused']));
    self::assertSame(404, $this->sendJson('POST', $this->path('bookmark'), $this->nonOwnerToken));
    self::assertSame(0, $this->countRowsByColumn('comment', 'resource_id', self::ID));
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', self::ID));
  }

  #[Test]
  public function theCommandsAcceptATypeDeclaringTheCapabilities(): void {
    $this->plug(Note::class);

    $this->dispatchComment(self::ID, $this->ownerId);
    $this->dispatchBookmark(self::ID, $this->nonOwnerId);

    self::assertSame(1, $this->countRowsByColumn('comment', 'resource_id', self::ID));
    self::assertSame(1, $this->countRowsByColumn('bookmark', 'resource_id', self::ID));
  }

  #[Test]
  public function theCommandsRefuseATypeDeclaringNeitherCapability(): void {
    $this->plug(Album::class);

    $this->assertRefused(fn () => $this->dispatchComment(self::ID, $this->ownerId));
    $this->assertRefused(fn () => $this->dispatchBookmark(self::ID, $this->nonOwnerId));

    self::assertSame(0, $this->countRowsByColumn('comment', 'resource_id', self::ID));
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', self::ID));
  }
}
