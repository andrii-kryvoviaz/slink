<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetImageAnalytics;

use Psr\Clock\ClockInterface;
use Slink\Image\Domain\Repository\ImageAnalyticsRepositoryInterface;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Enum\Date\Period;
use Slink\Shared\Domain\ValueObject\Date\DateTime;

final readonly class GetImageAnalyticsQueryHandler implements QueryHandlerInterface {
  
  public function __construct(
    private ImageAnalyticsRepositoryInterface $repository,
    private ClockInterface $clock,
  ) {
  }
  
  /**
   * @param GetImageAnalyticsQuery $query
   * @return array<string, mixed>
   */
  public function __invoke(GetImageAnalyticsQuery $query): array {
    $origin = $this->repository->origin();
    
    if ($origin === null) {
      return $this->result([]);
    }
    
    $now = DateTime::createFromInterface($this->clock->now());
    $range = $query->getPeriod()->range($origin, $now);
    
    return $this->result($this->repository->getAnalytics($range));
  }
  
  /**
   * @param array<int, mixed> $data
   * @return array<string, mixed>
   */
  private function result(array $data): array {
    return [
      'data' => $data,
      'availableIntervals' => Period::all(),
    ];
  }
}