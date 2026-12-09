<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\ValueObject\Date;

use Slink\Shared\Domain\Enum\Date\DateStep;
use Slink\Shared\Domain\Exception\Date\DateIntervalException;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class DateRange extends AbstractValueObject {
  /**
   * @param DateTime $start
   * @param DateTime $end
   */
  private function __construct(
    private DateTime $start,
    private DateTime $end,
  ) {
    $this->validate();
  }
  
  /**
   * @param DateTime $start
   * @param DateTime $end
   * @return self
   */
  public static function create(DateTime $start, DateTime $end): self {
    return new self($start, $end);
  }
  
  /**
   * @throws DateTimeException
   */
  public static function fromString(string $start, string $end): self {
    return new self(DateTime::fromString($start), DateTime::fromString($end));
  }
  
  /**
   * @return DateTime
   */
  public function getStart(): DateTime {
    return $this->start;
  }
  
  /**
   * @return DateTime
   */
  public function getEnd(): DateTime {
    return $this->end;
  }
  
  /**
   * @return DateStep
   */
  public function getStep(): DateStep {
    $diff = $this->start->diff($this->end);
    
    if($diff->days === 0) {
      return DateStep::HOUR;
    }
    
    if($diff->days <= 31) {
      return DateStep::DAY;
    }
    
    if($diff->days <= 365) {
      return DateStep::MONTH;
    }
    
    return DateStep::YEAR;
  }
  
  /**
   * @return void
   */
  private function validate(): void {
    if($this->start->isAfter($this->end)) {
      throw new DateIntervalException('Start date must be before end date');
    }
  }
}