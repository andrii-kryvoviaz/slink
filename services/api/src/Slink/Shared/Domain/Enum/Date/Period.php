<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Enum\Date;

use Slink\Shared\Domain\Enum\ValidatorAwareEnumTrait;
use Slink\Shared\Domain\ValueObject\Date\DateRange;
use Slink\Shared\Domain\ValueObject\Date\DateTime;

enum Period: string {
  use ValidatorAwareEnumTrait;

  case TODAY = 'today';
  case CURRENT_WEEK = 'current_week';
  case LAST_WEEK = 'last_week';
  case LAST_7_DAYS = 'last_7_days';
  case CURRENT_MONTH = 'current_month';
  case LAST_MONTH = 'last_month';
  case LAST_30_DAYS = 'last_30_days';
  case CURRENT_YEAR = 'current_year';
  case ALL_TIME = 'all_time';

  public function toString(): string {
    return match ($this) {
      self::TODAY => 'Today',
      self::CURRENT_WEEK => 'Current Week',
      self::LAST_WEEK => 'Last Week',
      self::LAST_7_DAYS => 'Last 7 Days',
      self::CURRENT_MONTH => 'Current Month',
      self::LAST_MONTH => 'Last Month',
      self::LAST_30_DAYS => 'Last 30 Days',
      self::CURRENT_YEAR => 'Current Year',
      self::ALL_TIME => 'All Time',
    };
  }

  /**
   * @return array<string, string>
   */
  public static function all(): array {
    $cases = self::cases();

    return array_reduce(
      $cases,
      function ($carry, $item) {
        $carry[$item->value] = $item->toString();
        return $carry;
      },
      []
    );
  }

  public function range(DateTime $origin, DateTime $now): DateRange {
    $day = $now->setTime(0, 0, 0);

    return match ($this) {
      self::TODAY => DateRange::create($day, $now->modify('next hour')),
      self::CURRENT_WEEK => DateRange::create($day->modify('this week'), $now->modify('sunday')->setTime(23, 59, 59)),
      self::LAST_WEEK => DateRange::create($day->modify('last week'), $now->modify('last week')->modify('sunday')->setTime(23, 59, 59)),
      self::LAST_7_DAYS => DateRange::create($day->modify('-7 days'), $now),
      self::CURRENT_MONTH => DateRange::create($day->modify('first day of this month'), $now->modify('last day of this month')),
      self::LAST_MONTH => DateRange::create($day->modify('first day of last month'), $now->modify('last day of last month')),
      self::LAST_30_DAYS => DateRange::create($day->modify('-30 days'), $now),
      self::CURRENT_YEAR => DateRange::create($day->modify('first day of january this year'), $now->modify('last day of december this year')),
      self::ALL_TIME => DateRange::create($origin, $now),
    };
  }
}