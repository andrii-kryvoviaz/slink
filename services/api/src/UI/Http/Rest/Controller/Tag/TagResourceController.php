<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Tag;

use Slink\Media\Application\Command\TagMedia\TagMediaCommand;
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
#[Route(path: '/{type}/{id}/tags/{tagId}', name: 'tag_resource', methods: ['POST'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class TagResourceController {
  use CommandTrait;

  public function __invoke(
    Taggable $subject,
    string $tagId,
    #[CurrentUser] UserInterface $user
  ): ApiResponse {
    $command = new TagMediaCommand($subject->resource()->id()->toString(), $tagId);
    
    $this->handle($command->withContext([
      'userId' => $user->getIdentifier()
    ]));

    return ApiResponse::empty();
  }
}