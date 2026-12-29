<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Tag;

use Slink\Media\Application\Command\UntagMedia\UntagMediaCommand;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Resource\Domain\Taggable;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/tags/{tagId}', name: 'untag_resource', methods: ['DELETE'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class UntagResourceController {
  use CommandTrait;

  public function __invoke(
    Taggable $subject,
    string $tagId,
    #[CurrentUser] UserInterface $user
  ): ApiResponse {
    $command = new UntagMediaCommand($subject->resource()->id()->toString(), $tagId);
    
    $this->handle($command->withContext([
      'userId' => $user->getIdentifier()
    ]));

    return ApiResponse::empty();
  }
}