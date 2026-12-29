<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Analytics;

use Slink\Media\Application\Query\GetMediaAnalytics\GetMediaAnalyticsQuery;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Domain\Enum\UserRole;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route('/analytics/media', name: 'get_media_analytics', methods: ['GET'])]
#[IsGranted(UserRole::Admin->value)]
final readonly class GetMediaAnalyticsController {
  use QueryTrait;
  
  public function __invoke(
    #[MapQueryString] GetMediaAnalyticsQuery $query
  ): ApiResponse {
    $analytics = $this->ask($query);
    
    return ApiResponse::fromPayload($analytics);
  }
}
