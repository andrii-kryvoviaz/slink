<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image\ChunkedUpload;

use Slink\Media\Application\Service\Upload\UploadGuard;
use Slink\Media\Infrastructure\ChunkedUpload\UploadToken;
use Slink\Media\Infrastructure\ChunkedUpload\UploadTokenCodec;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Domain\ValueObject\Size;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Controller\Image\ChunkedUpload\Request\InitUploadRequest;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/upload/chunked', name: 'init_chunked_upload', methods: ['POST'])]
#[IsGranted(GuestAccessVoter::GUEST_UPLOAD_ALLOWED)]
final readonly class InitController {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private UploadTokenCodec $tokenCodec,
    private ConfigurationProviderInterface $configurationProvider,
    private UploadGuard $guard,
  ) {
  }

  public function __invoke(
    #[MapRequestPayload] InitUploadRequest $request,
    #[CurrentUser] ?UserInterface $user,
  ): ApiResponse {
    $this->guard->check($request->mimeType, $request->totalSize);

    $chunkSize = Size::parse($this->configurationProvider->get('media.chunkSize'))->bytes;
    $totalChunks = \max(1, (int) \ceil($request->totalSize / $chunkSize));

    $token = UploadToken::create(
      uploadId: ID::generate()->toString(),
      ownerId: $user?->getIdentifier(),
      isGuest: $user === null,
      fileName: $request->fileName,
      totalSize: $request->totalSize,
      mimeType: $request->mimeType,
      isPublic: $request->isPublic,
      description: $request->description,
      tagIds: $request->tagIds,
      collectionIds: $request->collectionIds,
      totalChunks: $totalChunks,
      expiresAt: \time() + UploadTokenCodec::TTL,
    );

    return ApiResponse::fromPayload([
      'data' => [
        'uploadId' => $token->getUploadId(),
        'token' => $this->tokenCodec->encode($token),
        'chunkSize' => $chunkSize,
      ],
    ], Response::HTTP_CREATED);
  }
}
