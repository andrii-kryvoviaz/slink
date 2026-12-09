<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Repository;

use Slink\Shared\Domain\ValueObject\Date\DateRange;
use Slink\Shared\Domain\ValueObject\Date\DateTime;

interface ImageAnalyticsRepositoryInterface {
  public function origin(): ?DateTime;
  
  /**
   * @return array<int, mixed>
   */
  public function getAnalytics(DateRange $range): array;
}