<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Command\ChangeTags\ChangeTagsCommand;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandTrait;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/media/batch/tags', name: 'batch_change_tags', methods: ['POST'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class ChangeTagsController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload] ChangeTagsCommand $command,
  ): ApiResponse {
    /** @var Outcome $outcome */
    $outcome = $this->handleSync($command);

    return ApiResponse::fromPayload($outcome->toArray());
  }
}
