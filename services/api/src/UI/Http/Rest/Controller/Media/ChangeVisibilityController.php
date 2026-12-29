<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Media\Application\Command\ChangeVisibility\ChangeVisibilityCommand;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandTrait;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/media/batch/visibility', name: 'batch_change_visibility', methods: ['POST'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class ChangeVisibilityController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload(serializationContext: [AbstractObjectNormalizer::DISABLE_TYPE_ENFORCEMENT => false])] ChangeVisibilityCommand $command,
  ): ApiResponse {
    /** @var Outcome $outcome */
    $outcome = $this->handleSync($command);

    return ApiResponse::fromPayload($outcome->toArray());
  }
}
