<?php

declare(strict_types=1);

namespace Slink\Share\Application\Query\GetExternalUploadResponse;

use Slink\Share\Application\Command\CreateShare\CreateShareCommand;
use Slink\Share\Application\Command\PublishShare\PublishShareCommand;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Share\Domain\ValueObject\ShareParams;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Repository\UserPreferencesRepositoryInterface;

final readonly class GetExternalUploadResponseHandler implements QueryHandlerInterface {
  public function __construct(
    private CommandBusInterface $commandBus,
    private ShareUrlBuilderInterface $shareUrlBuilder,
    private ShareServiceInterface $shareService,
    private UserPreferencesRepositoryInterface $preferencesRepository,
  ) {}

  /**
   * @return array<string, string>
   */
  public function __invoke(GetExternalUploadResponseQuery $query): array {
    $mediaId = $query->getMediaId();
    $fileName = $query->getFileName();
    $autoPublish = $this->shouldAutoPublish($query->getUserId());

    $url = $this->createShareAndResolveUrl($mediaId, $fileName, new Variant(), $autoPublish);
    $thumbnailUrl = $this->createShareAndResolveUrl($mediaId, $query->getPreviewName(), new Variant(parameters: ['width' => 300, 'height' => 300, 'crop' => true]), $autoPublish);

    return [
      'url' => $url,
      'thumbnailUrl' => $thumbnailUrl,
      'id' => $mediaId
    ];
  }

  private function shouldAutoPublish(string $userId): bool {
    $view = $this->preferencesRepository->findByUserId($userId);

    if ($view === null) {
      return false;
    }

    return $view->getPreferences()->getExternalUploadAutoPublish() === true;
  }

  private function createShareAndResolveUrl(
    string $mediaId,
    string $fileName,
    Variant $variant,
    bool $autoPublish,
  ): string {
    $targetPath = $this->shareUrlBuilder->buildTargetPath($mediaId, $fileName, $variant);
    $params = ShareParams::withTargetPath(ID::fromString($mediaId), $targetPath);

    $result = $this->commandBus->handleSync(new CreateShareCommand($params));
    $share = $result->getShare();

    if ($autoPublish && !$share->isPublished()) {
      $this->commandBus->handleSync(new PublishShareCommand($share->aggregateRootId()->toString()));
    }

    return $this->shareService->resolveUrl($share, isAbsolute:false);
  }
}
