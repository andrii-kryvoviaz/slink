<?php

declare(strict_types=1);

namespace Unit\Slink\Shared\Domain\Enum\Date;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Enum\Date\Period;
use Slink\Shared\Domain\Enum\Date\DateStep;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;

final class PeriodTest extends TestCase {
  /**
   * @return array<string, array{Period, string, string, string}>
   */
  public static function boundsProvider(): array {
    return [
      'today on a sunday' => [Period::TODAY, '2026-12-06 15:30:00', '2026-12-06 00:00:00', '2026-12-06 23:59:59'],
      'current week on a sunday' => [Period::CURRENT_WEEK, '2026-12-06 15:30:00', '2026-11-30 00:00:00', '2026-12-06 23:59:59'],
      'last week on a sunday' => [Period::LAST_WEEK, '2026-12-06 15:30:00', '2026-11-23 00:00:00', '2026-11-29 23:59:59'],
      'current week on a monday' => [Period::CURRENT_WEEK, '2026-12-07 09:00:00', '2026-12-07 00:00:00', '2026-12-13 23:59:59'],
      'current month at month end' => [Period::CURRENT_MONTH, '2026-03-31 10:00:00', '2026-03-01 00:00:00', '2026-03-31 10:00:00'],
      'last month at month end' => [Period::LAST_MONTH, '2026-03-31 10:00:00', '2026-02-01 00:00:00', '2026-02-28 10:00:00'],
      'last 30 days at month end' => [Period::LAST_30_DAYS, '2026-03-31 10:00:00', '2026-03-01 00:00:00', '2026-03-31 10:00:00'],
      'current year on dec 31' => [Period::CURRENT_YEAR, '2026-12-31 22:15:00', '2026-01-01 00:00:00', '2026-12-31 22:15:00'],
      'last 7 days on dec 31' => [Period::LAST_7_DAYS, '2026-12-31 22:15:00', '2026-12-24 00:00:00', '2026-12-31 22:15:00'],
      'current week on dec 31' => [Period::CURRENT_WEEK, '2026-12-31 22:15:00', '2026-12-28 00:00:00', '2027-01-03 23:59:59'],
      'today on jan 1' => [Period::TODAY, '2027-01-01 08:00:00', '2027-01-01 00:00:00', '2027-01-01 23:59:59'],
      'last week on jan 1' => [Period::LAST_WEEK, '2027-01-01 08:00:00', '2026-12-21 00:00:00', '2026-12-27 23:59:59'],
      'last month on jan 1' => [Period::LAST_MONTH, '2027-01-01 08:00:00', '2026-12-01 00:00:00', '2026-12-31 08:00:00'],
      'current month on jan 1' => [Period::CURRENT_MONTH, '2027-01-01 08:00:00', '2027-01-01 00:00:00', '2027-01-31 08:00:00'],
      'last 30 days on jan 1' => [Period::LAST_30_DAYS, '2027-01-01 08:00:00', '2026-12-02 00:00:00', '2027-01-01 08:00:00'],
      'current year on jan 1' => [Period::CURRENT_YEAR, '2027-01-01 08:00:00', '2027-01-01 00:00:00', '2027-12-31 08:00:00'],
    ];
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  #[DataProvider('boundsProvider')]
  public function itBoundsBoundedPeriodsByTheCalendarIgnoringTheOrigin(Period $period, string $now, string $start, string $end): void {
    $moment = DateTime::fromString($now . '+00:00');
    $origin = $moment->modify('-1 minute');

    $range = $period->range($origin, $moment);

    $this->assertSame($start, $range->getStart()->format('Y-m-d H:i:s'));
    $this->assertSame($end, $range->getEnd()->format('Y-m-d H:i:s'));
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itKeepsTodayWithinTheSameDayAndHourlyLateInTheEvening(): void {
    $now = DateTime::fromString('2026-12-06 23:30:00+00:00');

    $range = Period::TODAY->range($now->modify('-1 minute'), $now);

    $this->assertSame('2026-12-06 00:00:00', $range->getStart()->format('Y-m-d H:i:s'));
    $this->assertSame('2026-12-06 23:59:59', $range->getEnd()->format('Y-m-d H:i:s'));
    $this->assertSame(DateStep::HOUR, $range->getStep());
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itStartsAllTimeAtTheOrigin(): void {
    $origin = DateTime::fromString('2024-05-10 12:00:00+00:00');
    $now = DateTime::fromString('2026-12-06 15:30:00+00:00');

    $range = Period::ALL_TIME->range($origin, $now);

    $this->assertSame('2024-05-10 12:00:00', $range->getStart()->format('Y-m-d H:i:s'));
    $this->assertSame('2026-12-06 15:30:00', $range->getEnd()->format('Y-m-d H:i:s'));
  }
}
