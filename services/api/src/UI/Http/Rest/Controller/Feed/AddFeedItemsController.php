<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

use Slink\Feed\Application\Command\AddItems\AddItemsCommand;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandTrait;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/feeds/{feedId}/items', name: 'add_feed_items', methods: ['POST'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class AddFeedItemsController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload] AddItemsCommand $command,
  ): ApiResponse {
    /** @var Outcome $outcome */
    $outcome = $this->handleSync($command);

    return ApiResponse::fromPayload($outcome->toArray(), ApiResponse::HTTP_CREATED);
  }
}
