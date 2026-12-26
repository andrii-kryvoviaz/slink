<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Application\Service\Upload\Stage\AuthorizeCollectionsStage;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

#[Group('sc-1217')]
class AuthorizeCollectionsStageTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @throws Exception
   */
  #[Test]
  public function itPassesThroughForAnonymousUpload(): void {
    $access = $this->createMock(AuthorizationCheckerInterface::class);
    $access->expects($this->never())->method('isGranted');

    $stage = new AuthorizeCollectionsStage($this->feeds(), $access);
    $context = $this->uploadContext($this->createStub(File::class), collectionIds: [ID::generate()->toString()]);

    $this->assertSame($context, $stage->process($context));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itThrowsWhenCollectionAccessIsDenied(): void {
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);

    $stage = new AuthorizeCollectionsStage($this->feeds(), $access);
    $context = $this->uploadContext(
      $this->createStub(File::class),
      userId: ID::generate(),
      collectionIds: [ID::generate()->toString()],
    );

    $this->expectException(CollectionAccessDeniedException::class);

    $stage->process($context);
  }

  /**
   * @throws Exception
   */
  #[Test]
  #[Group('sc-1221')]
  public function itAsksToAddToEachCollectionFeedWithoutAResource(): void {
    $access = $this->createMock(AuthorizationCheckerInterface::class);
    $access
      ->expects($this->exactly(2))
      ->method('isGranted')
      ->with(FeedAccess::Add, $this->callback(
        static fn (mixed $subject): bool => $subject instanceof FeedAccessContext && $subject->resource === null,
      ))
      ->willReturn(true);

    $stage = new AuthorizeCollectionsStage($this->feeds(), $access);
    $context = $this->uploadContext(
      $this->createStub(File::class),
      userId: ID::generate(),
      collectionIds: [ID::generate()->toString(), ID::generate()->toString()],
    );

    $result = $stage->process($context);

    $this->assertCount(2, $result->collections());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itThrowsWhenACollectionIsMissing(): void {
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);
    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('collections')->willReturn([Feed::collection(ID::generate()->toString())]);

    $stage = new AuthorizeCollectionsStage($feeds, $access);
    $context = $this->uploadContext(
      $this->createStub(File::class),
      userId: ID::generate(),
      collectionIds: [ID::generate()->toString(), ID::generate()->toString()],
    );

    $this->expectException(NotFoundException::class);

    $stage->process($context);
  }

  private function feeds(): FeedRepositoryInterface {
    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('collections')->willReturnCallback(static fn (array $ids): array => array_map(Feed::collection(...), $ids));

    return $feeds;
  }
}
