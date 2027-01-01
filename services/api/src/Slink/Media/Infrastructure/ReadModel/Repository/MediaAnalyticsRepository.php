<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ReadModel\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\NonUniqueResultException;
use Slink\Media\Domain\Repository\MediaAnalyticsRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\Date\DateRange;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Mapping\AnalyticsCountable;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class MediaAnalyticsRepository extends AbstractRepository implements MediaAnalyticsRepositoryInterface {
  
  /**
   * @return string
   */
  static protected function entityClass(): string {
    return MediaView::class;
  }
  
  /**
   * @throws NonUniqueResultException
   */
  public function origin(): ?DateTime {
    $first = $this->createQueryBuilder('i')
      ->join('i.resource', 'r')
      ->orderBy('r.createdAt', 'ASC')
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();
    
    if (!$first instanceof MediaView) {
      return null;
    }
    
    return $first->getResource()->getCreatedAt();
  }
  
  /**
   * @inheritDoc
   * @throws Exception
   */
  public function getAnalytics(DateRange $range): array {
    $step = $range->getStep();
    $interval = $step->toInterval();
    $format = $step->toFormat();
    
    $timezone = new \DateTimeZone('UTC');
    $dateStart = $range->getStart()->setTimezone($timezone);
    $dateEnd = $range->getEnd()->setTimezone($timezone);
    
    $sql = <<<SQL
      WITH RECURSIVE all_intervals AS (
        SELECT
          :start_date AS interval_start,
          DATETIME(:start_date, :interval) AS interval_end
        WHERE :start_date <= :end_date
    
        UNION ALL
    
        SELECT
          interval_end AS interval_start,
          DATETIME(interval_end, :interval) AS interval_end
        FROM all_intervals
        WHERE interval_end < :end_date
      ),
      analytics_data AS (
        SELECT
          ai.interval_start,
          ai.interval_end,
          COUNT(i.created_at) AS image_count
        FROM all_intervals ai
        LEFT JOIN resource i
          ON i.type IN (:types)
          AND i.created_at >= ai.interval_start
          AND i.created_at < ai.interval_end
        GROUP BY ai.interval_start, ai.interval_end
      )
      SELECT
        interval_start AS date,
        interval_end,
        image_count AS count
      FROM analytics_data;
    SQL;
    
    $result = $this->getEntityManager()->getConnection()->executeQuery($sql, [
      'start_date' => $dateStart->format('Y-m-d H:i:s'),
      'end_date' => $dateEnd->format('Y-m-d H:i:s'),
      'interval' => $interval,
      'types' => array_column(ResourceType::under(Segment::Media), 'value'),
    ], ['types' => ArrayParameterType::STRING])->fetchAllAssociative();
    
    return array_map(function(array $row) use ($format) {
      $analytics = AnalyticsCountable::fromPayload($row);
      
      return [
        'date' => $analytics->getFormattedDate($format),
        'count' => $analytics->getCount(),
      ];
    }, $result);
  }
}