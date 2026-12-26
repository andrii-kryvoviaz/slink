<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Share\Application\Command\CreateShare\CreateShareCommand;
use Slink\Share\Application\Command\CreateShare\CreateShareResult;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\ValueObject\ShareParams;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Tests\Integration\Http\Double\Clip;
use Tests\Integration\Http\Double\VideoResourceAdapter;
use Tests\Integration\Http\ShareTypeKernel;
use Tests\Integration\Http\Voter\AccessTestCase;
use Tests\Support\ShareSeams;

#[Group('sc-1218')]
final class ShareableTypeTest extends AccessTestCase {
  use ShareSeams;

  private const string CREATED_AT = '2026-01-01 00:00:00';

  protected static ?string $class = null;

  #[\Override]
  protected static function getKernelClass(): string {
    return ShareTypeKernel::class;
  }

  #[Test]
  public function aNewShareableTypeIsSharedThroughItsAdapterAlone(): void {
    $this->bootActors();
    $video = $this->video();
    $this->register(Clip::class, $video);

    $shareId = $this->create(self::params('fromShareable', $video));

    self::assertSame(
      [
        'resource_id' => $video->id()->toString(),
        'target_url' => '/video/' . $video->id()->toString(),
        'is_published' => 1,
      ],
      $this->database()->fetchAssociative('SELECT resource_id, target_url, is_published FROM share WHERE uuid = ?', [$shareId]),
    );

    $code = $this->database()->fetchOne('SELECT short_code FROM short_url WHERE share_id = ?', [$shareId]);
    self::assertIsString($code);
    $expected = [
      'shareId' => $shareId,
      'type' => 'video',
      'shareUrl' => 'http://localhost/v/' . $code,
      'name' => 'holiday clip',
    ];

    self::assertSame([$expected], $this->listed('type=video'));
    self::assertSame([$expected], $this->listed('type=all'));
    self::assertSame([$expected], $this->listedAt(\sprintf('/api/media/%s/shares', $video->id()->toString())));
    self::assertSame([], $this->listed('type=image'));
    self::assertSame(['View'], $this->grantedBy('SharedResourceVoter', 'nonOwner', $video));
  }

  #[Test]
  public function theAdapterOfANewTypeGatesGuestsAndItsOwnerManagesTheShare(): void {
    $this->bootActors();
    $video = $this->video();
    $this->register(Clip::class, $video);
    $shareId = $this->create(self::params('fromShareable', $video));
    $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);

    $this->setAccessSettings(['requireAuthForCollectionShares' => true]);
    self::assertSame(404, $this->unlockShare($shareId, self::SHARE_PASSWORD)[0]);

    $this->setAccessSettings(['requireAuthForMediaShares' => true]);
    self::assertSame(204, $this->unlockShare($shareId, self::SHARE_PASSWORD)[0]);

    $unpublish = \sprintf('/api/share/%s/unpublish', $shareId);
    self::assertSame(400, $this->apiRequest('PUT', $unpublish, $this->nonOwnerToken));
    self::assertSame(204, $this->apiRequest('PUT', $unpublish, $this->ownerToken));
  }

  #[Test]
  public function aTypeThatDoesNotImplementShareableIsRefusedAndNothingIsWritten(): void {
    $this->bootActors();
    $video = $this->video();
    $this->register(\stdClass::class, $video);
    $params = self::params('withTargetPath', $video, TargetPath::fromString('/video/' . $video->id()->toString()));

    $failure = null;

    try {
      $this->create($params);
    } catch (\Throwable $exception) {
      $failure = $exception;
    }

    while ($failure !== null && !$failure instanceof NotFoundException) {
      $failure = $failure->getPrevious();
    }

    self::assertInstanceOf(NotFoundException::class, $failure);
    self::assertSame(0, (int) $this->database()->fetchOne('SELECT COUNT(*) FROM share'));
    self::assertSame(0, (int) $this->database()->fetchOne('SELECT COUNT(*) FROM short_url'));
  }

  /**
   * @param class-string $resourceClass
   */
  private function register(string $resourceClass, Resource $video): void {
    $id = $video->id()->toString();
    $adapter = $this->createStub(ShareableMetaProviderInterface::class);

    foreach ($this->answersFor($id) as $method => $answer) {
      $adapter->method($method)->willReturn($answer);
    }

    static::getContainer()->set(ShareTypeKernel::RESOURCE_ADAPTER, new VideoResourceAdapter($resourceClass, $video));
    static::getContainer()->set(ShareTypeKernel::SHARE_ADAPTER, $adapter);
  }

  /**
   * @return array<string, mixed>
   */
  private function answersFor(string $id): array {
    return [
      'supports' => ResourceType::Video,
      'guestGate' => GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED,
      'grants' => ResourceAccess::View,
      'prefix' => 'v',
      'targetPath' => TargetPath::fromString('/video/' . $id),
      'autoPublish' => true,
      'resolve' => [$id => ['id' => $id, 'name' => 'holiday clip', 'previewUrl' => null]],
    ];
  }

  private function video(): Resource {
    $id = ID::generate();
    $this->database()->insert('resource', [
      'uuid' => $id->toString(),
      'type' => 'video',
      'user_id' => $this->ownerId,
      'views' => 0,
      'created_at' => self::CREATED_AT,
    ]);

    return Resource::fromStored($id, ResourceType::Video, ID::fromString($this->ownerId), 0, DateTime::fromString(self::CREATED_AT));
  }

  private function create(ShareParams $params): string {
    $this->forgetLoadedRows();

    /** @var TokenStorageInterface $tokens */
    $tokens = static::getContainer()->get(TokenStorageInterface::class);
    $tokens->setToken(self::tokenFor($this->ownerId));

    $result = $this->commandBus()->handleSync(new CreateShareCommand($params));
    self::assertInstanceOf(CreateShareResult::class, $result);
    $this->forgetLoadedRows();

    return $result->getShare()->getId();
  }

  /**
   * @return list<array{shareId: string, type: string, shareUrl: string, name: string}>
   */
  private function listed(string $query): array {
    return $this->listedAt('/api/shares?' . $query);
  }

  /**
   * @return list<array{shareId: string, type: string, shareUrl: string, name: string}>
   */
  private function listedAt(string $url): array {
    $this->forgetLoadedRows();
    self::assertSame(200, $this->apiRequest('GET', $url, $this->ownerToken));

    /** @var array{data: list<array{shareId: string, type: string, shareUrl: string, shareable: array{name: string}}>} $payload */
    $payload = $this->responsePayload();

    return \array_map(static fn (array $share): array => [
      'shareId' => $share['shareId'],
      'type' => $share['type'],
      'shareUrl' => $share['shareUrl'],
      'name' => $share['shareable']['name'],
    ], $payload['data']);
  }

  private function database(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager->getConnection();
  }
}
