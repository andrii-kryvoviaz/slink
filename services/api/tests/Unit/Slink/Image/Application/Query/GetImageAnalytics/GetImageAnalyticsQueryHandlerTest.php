<?php

declare(strict_types=1);

namespace Unit\Slink\Image\Application\Query\GetImageAnalytics;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Query\GetImageAnalytics\GetImageAnalyticsQuery;
use Slink\Image\Application\Query\GetImageAnalytics\GetImageAnalyticsQueryHandler;
use Slink\Image\Domain\Repository\ImageAnalyticsRepositoryInterface;
use Slink\Shared\Domain\Enum\Date\Period;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\Date\DateRange;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Clock\MockClock;

final class GetImageAnalyticsQueryHandlerTest extends TestCase {
  #[Test]
  public function itReturnsNoDataWithoutUploads(): void {
    $repository = $this->createStub(ImageAnalyticsRepositoryInterface::class);
    $repository->method('origin')->willReturn(null);

    $handler = new GetImageAnalyticsQueryHandler($repository, new MockClock('2026-12-06 15:30:00'));

    $this->assertSame(
      ['data' => [], 'availableIntervals' => Period::all()],
      $handler(new GetImageAnalyticsQuery(Period::ALL_TIME->value)),
    );
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itQueriesAllTimeFromTheFirstUploadToNow(): void {
    $repository = $this->createStub(ImageAnalyticsRepositoryInterface::class);
    $repository->method('origin')->willReturn(DateTime::fromString('2024-05-10 12:00:00+00:00'));
    $repository->method('getAnalytics')->willReturnCallback(static fn (DateRange $range): array => [
      $range->getStart()->format('Y-m-d H:i:s'),
      $range->getEnd()->format('Y-m-d H:i:s'),
    ]);

    $handler = new GetImageAnalyticsQueryHandler($repository, new MockClock('2026-12-06 15:30:00', 'UTC'));

    $this->assertSame(
      ['data' => ['2024-05-10 12:00:00', '2026-12-06 15:30:00'], 'availableIntervals' => Period::all()],
      $handler(new GetImageAnalyticsQuery(Period::ALL_TIME->value)),
    );
  }
}
