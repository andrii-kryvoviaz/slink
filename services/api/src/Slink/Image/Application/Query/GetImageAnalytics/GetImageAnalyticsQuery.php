<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetImageAnalytics;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Domain\Enum\Date\Period;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetImageAnalyticsQuery implements QueryInterface {
  public function __construct(
    #[Assert\Choice(callback: [Period::class, 'values'])]
    private string $dateInterval = Period::LAST_7_DAYS->value
  ) {
  }
  
  public function getPeriod(): Period {
    return Period::from($this->dateInterval);
  }
}