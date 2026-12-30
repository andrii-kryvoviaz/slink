<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\External;

use Slink\Media\Application\Command\UploadMedia\UploadMediaCommand;
use Slink\Media\Application\Command\UploadMedia\UploadMediaResult;
use Slink\Share\Application\Query\GetExternalUploadResponse\GetExternalUploadResponseQuery;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Http\RequestValueResolver\FileRequestValueResolver;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\ApiKeyUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: 'external/upload', name: 'external_upload', methods: ['POST', 'PUT'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UploadController {
  use CommandTrait;
  use QueryTrait;
  
  public function __invoke(
    #[MapRequestPayload(
      resolver: FileRequestValueResolver::class,
      serializationContext: [
        FileRequestValueResolver::ALIASES => UploadMediaCommand::ALIASES,
        AbstractObjectNormalizer::DISABLE_TYPE_ENFORCEMENT => false,
      ],
    )] UploadMediaCommand $command,
    #[CurrentUser] ApiKeyUser $user
  ): ApiResponse {
    $mediaId = $command->getId()->toString();

    /** @var UploadMediaResult $result */
    $result = $this->handleSync($command->withContext([
      'userId' => $user->getIdentifier()
    ]));

    $query = new GetExternalUploadResponseQuery(
      $mediaId,
      $result->getFileName(),
      $user->getIdentifier(),
      $result->getPreviewName(),
    );
    
    $response = $this->ask($query);
    
    return ApiResponse::fromPayload($response, 201);
  }
}
