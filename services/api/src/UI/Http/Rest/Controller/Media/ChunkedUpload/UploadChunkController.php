<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media\ChunkedUpload;

use Slink\Media\Infrastructure\ChunkedUpload\ChunkedUploadCompleter;
use Slink\Media\Infrastructure\ChunkedUpload\Storage\ChunkStorageInterface;
use Slink\Media\Infrastructure\ChunkedUpload\UploadToken;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(
  path: '/upload/chunked/{uploadId}/{index}',
  name: 'upload_chunk',
  requirements: ['uploadId' => Requirement::UUID, 'index' => '\d+'],
  methods: ['PUT'],
)]
#[IsGranted(GuestAccessVoter::GUEST_UPLOAD_ALLOWED)]
final readonly class UploadChunkController {
  private const string COMPLETE_HEADER = 'X-Upload-Complete';

  public function __construct(
    private ChunkStorageInterface $chunkStorage,
    private ChunkedUploadCompleter $completer,
  ) {
  }

  public function __invoke(
    string $uploadId,
    int $index,
    Request $request,
    UploadToken $token,
  ): ApiResponse {
    if ($this->isCompletionRequest($request)) {
      return $this->handleCompletion($token, $index, $request);
    }

    $this->storeChunk($token, $index, $request);

    return ApiResponse::fromPayload([
      'data' => [
        'index' => $index,
      ],
    ]);
  }

  private function handleCompletion(UploadToken $token, int $index, Request $request): ApiResponse {
    \set_time_limit(0);

    $completedMediaId = $this->chunkStorage->findCompletedMediaId($token->getUploadId());

    if ($completedMediaId !== null) {
      return $this->createdResponse($completedMediaId, $token, Response::HTTP_OK);
    }

    $this->storeChunk($token, $index, $request);

    $result = $this->completer->complete($token);

    return $this->createdResponse(
      $result->mediaId,
      $token,
      $result->created ? Response::HTTP_CREATED : Response::HTTP_OK,
    );
  }

  private function storeChunk(UploadToken $token, int $index, Request $request): void {
    $content = $request->getContent();
    $token->admit($index, \strlen($content));

    $this->chunkStorage->writeChunk($token->getUploadId(), $index, $content);
  }

  private function createdResponse(string $mediaId, UploadToken $token, int $status): ApiResponse {
    return ApiResponse::fromPayload([
      'data' => [
        'id' => $mediaId,
      ],
    ], $status);
  }

  private function isCompletionRequest(Request $request): bool {
    return \filter_var($request->headers->get(self::COMPLETE_HEADER), FILTER_VALIDATE_BOOLEAN);
  }
}
