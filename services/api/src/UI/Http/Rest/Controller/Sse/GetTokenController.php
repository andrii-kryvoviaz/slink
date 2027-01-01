<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Sse;

use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Shared\Domain\Enum\TopicAccess;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/sse/token', name: 'get_sse_token', methods: ['GET'])]
final readonly class GetTokenController {
  public function __construct(
    private HubInterface $hub,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(TopicInterface ...$topic): ApiResponse {
    foreach ($topic as $requested) {
      if (!$this->access->isGranted(TopicAccess::Subscribe->value, $requested)) {
        throw new AccessDeniedException();
      }
    }

    $factory = $this->hub->getFactory();

    if ($factory === null) {
      throw new \LogicException('The Mercure hub has no token factory.');
    }

    $token = $factory->create([new Grant([Grant::ACTION_SUBSCRIBE], \array_map(\strval(...), \array_values($topic)))]);

    return ApiResponse::fromPayload(['token' => $token]);
  }
}
