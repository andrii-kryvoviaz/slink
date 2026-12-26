<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Notification\Application\Query\GetNotifications;

use Doctrine\ORM\Tools\Pagination\Paginator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Notification\Application\Query\GetNotifications\GetNotificationsHandler;
use Slink\Notification\Application\Query\GetNotifications\GetNotificationsQuery;
use Slink\Notification\Domain\Enum\NotificationType;
use Slink\Notification\Domain\Filter\NotificationListFilter;
use Slink\Notification\Domain\Repository\NotificationRepositoryInterface;
use Slink\Notification\Infrastructure\ReadModel\View\NotificationView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Shared\Application\Http\Collection;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class GetNotificationsHandlerTest extends TestCase {
  private function handler(NotificationRepositoryInterface $notificationRepository): GetNotificationsHandler {
    $adapters = new ResourceAdapterLocator(new ServiceLocator([
      ResourceType::Image->value => fn (): ResourceAdapterInterface => $this->createStub(ResourceAdapterInterface::class),
    ]));

    return new GetNotificationsHandler(
      $notificationRepository,
      $adapters,
      $this->createStub(VisibilityInterface::class),
      $this->createStub(ShareUrlBuilderInterface::class),
      $this->createStub(PublicImageUrlBuilderInterface::class),
    );
  }

  #[Test]
  public function itReturnsNotificationsCollection(): void {
    $notificationRepository = $this->createMock(NotificationRepositoryInterface::class);
    $userId = 'user-123';

    $paginator = $this->createStub(Paginator::class);
    $paginator->method('getIterator')->willReturn(new \ArrayIterator([]));
    $paginator->method('count')->willReturn(0);

    $notificationRepository->expects($this->once())
      ->method('findByUserId')
      ->with($userId, $this->isInstanceOf(NotificationListFilter::class), 1, 20)
      ->willReturn($paginator);

    $handler = $this->handler($notificationRepository);

    $query = new GetNotificationsQuery();

    $result = $handler($query, $userId);

    $this->assertInstanceOf(Collection::class, $result);
  }

  #[Test]
  public function itPassesPaginationParametersToRepository(): void {
    $notificationRepository = $this->createMock(NotificationRepositoryInterface::class);
    $userId = 'user-123';
    $page = 3;
    $limit = 50;

    $paginator = $this->createStub(Paginator::class);
    $paginator->method('getIterator')->willReturn(new \ArrayIterator([]));
    $paginator->method('count')->willReturn(0);

    $notificationRepository->expects($this->once())
      ->method('findByUserId')
      ->with($userId, $this->isInstanceOf(NotificationListFilter::class), $page, $limit)
      ->willReturn($paginator);

    $handler = $this->handler($notificationRepository);

    $query = new GetNotificationsQuery(page: $page, limit: $limit);

    $handler($query, $userId);
  }

  #[Test]
  public function itPassesQueryFilterToRepository(): void {
    $notificationRepository = $this->createMock(NotificationRepositoryInterface::class);
    $userId = 'user-123';
    $filter = new NotificationListFilter(NotificationType::COMMENT_REPLY, true);

    $paginator = $this->createStub(Paginator::class);
    $paginator->method('getIterator')->willReturn(new \ArrayIterator([]));
    $paginator->method('count')->willReturn(3);

    $notificationRepository->expects($this->once())
      ->method('findByUserId')
      ->with($userId, $this->identicalTo($filter), 1, 20)
      ->willReturn($paginator);

    $handler = $this->handler($notificationRepository);

    $result = $handler(new GetNotificationsQuery($filter), $userId);

    $this->assertEquals(3, $result->total);
  }

  #[Test]
  public function itTransformsNotificationsToItems(): void {
    $notificationRepository = $this->createStub(NotificationRepositoryInterface::class);
    $userId = 'user-123';

    $resource = $this->createStub(ResourceView::class);
    $resource->method('getType')->willReturn(ResourceType::Image);
    $notification1 = $this->createStub(NotificationView::class);
    $notification1->method('getReference')->willReturn($resource);
    $notification2 = $this->createStub(NotificationView::class);
    $notification2->method('getReference')->willReturn($resource);

    $paginator = $this->createStub(Paginator::class);
    $paginator->method('getIterator')->willReturn(new \ArrayIterator([$notification1, $notification2]));
    $paginator->method('count')->willReturn(2);

    $notificationRepository->method('findByUserId')->willReturn($paginator);

    $handler = $this->handler($notificationRepository);

    $query = new GetNotificationsQuery();

    $result = $handler($query, $userId);

    $this->assertCount(2, $result->data);
  }
}
