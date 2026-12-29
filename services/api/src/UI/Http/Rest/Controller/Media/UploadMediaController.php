<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Media\Application\Command\UploadMedia\UploadMediaCommand;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Http\RequestValueResolver\FileRequestValueResolver;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/media', name: 'upload_media', methods: ['POST'])]
#[IsGranted(GuestAccessVoter::GUEST_UPLOAD_ALLOWED)]
final class UploadMediaController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload(
      resolver: FileRequestValueResolver::class,
      serializationContext: [
        FileRequestValueResolver::ALIASES => UploadMediaCommand::ALIASES,
        AbstractObjectNormalizer::DISABLE_TYPE_ENFORCEMENT => false,
      ],
    )] UploadMediaCommand $command,
    #[CurrentUser] ?UserInterface $user
  ): ApiResponse {
    $this->handleSync($command->withContext(['userId' => $user?->getIdentifier()]));

    return ApiResponse::created(
      $command->getId()->toString(),
      $user !== null ? "media/{$command->getId()}" : null,
    );
  }
}
