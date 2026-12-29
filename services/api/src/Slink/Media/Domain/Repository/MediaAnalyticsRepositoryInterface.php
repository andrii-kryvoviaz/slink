<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Repository;

use Slink\Shared\Domain\ValueObject\Date\DateRange;
use Slink\Shared\Domain\ValueObject\Date\DateTime;

interface MediaAnalyticsRepositoryInterface {
  public function origin(): ?DateTime;
  
  /**
   * @return array<int, mixed>
   */
  public function getAnalytics(DateRange $range): array;
}