<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Sse;

use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Shared\Domain\Enum\TopicAccess;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/sse/token', name: 'get_sse_token', methods: ['GET'])]
#[IsGranted(TopicAccess::Subscribe->value, subject: 'topic')]
final readonly class GetTokenController {
  public function __construct(
    private HubInterface $hub,
  ) {
  }

  public function __invoke(?TopicInterface $topic = null): ApiResponse {
    if ($topic === null) {
      throw new AccessDeniedException();
    }

    $factory = $this->hub->getFactory();

    if ($factory === null) {
      throw new \LogicException('The Mercure hub has no token factory.');
    }

    $token = $factory->create([new Grant([Grant::ACTION_SUBSCRIBE], [(string) $topic])]);

    return ApiResponse::fromPayload(['token' => $token]);
  }
}
