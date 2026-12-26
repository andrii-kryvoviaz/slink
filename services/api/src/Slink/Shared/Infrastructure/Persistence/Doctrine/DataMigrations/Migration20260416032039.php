<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Media\Domain\Filter\MediaListFilter;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Share\Domain\Share;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;

final class Migration20260416032039 implements DataMigrationInterface {
  private const BATCH_SIZE = 100;

  public function __construct(
    private readonly MediaRepositoryInterface $mediaRepository,
    private readonly ShareRepositoryInterface $shareRepository,
    private readonly ShareStoreRepositoryInterface $shareStore,
    private readonly ShareServiceInterface $shareService,
    private readonly ShareUrlBuilderInterface $shareUrlBuilder,
    private readonly EntityManagerInterface $entityManager,
    private readonly ShareAdapterLocator $adapters,
  ) {}

  public function up(): void {
    $filter = new MediaListFilter(limit: null);
    $errors = [];
    $count = 0;

    foreach ($this->mediaRepository->findByFilter($filter) as $imageView) {
      try {
        $targetPath = $this->shareUrlBuilder->buildTargetPath(
          $imageView->getUuid(),
          $imageView->getFileName(),
          null,
          null,
          false,
        );

        if ($this->shareRepository->findByTargetPath($targetPath) !== null) {
          continue;
        }

        $context = $this->shareService->buildContext();
        $autoPublish = $this->adapters->get(ResourceType::Image)->autoPublish();

        $share = Share::create(
          ID::generate(),
          ID::fromString($imageView->getUuid()),
          ResourceType::Image,
          $targetPath,
          DateTime::now(),
          $context,
          $autoPublish,
        );
        $this->shareStore->store($share);

        if (++$count % self::BATCH_SIZE === 0) {
          $this->entityManager->flush();
          $this->entityManager->clear();
        }
      } catch (\Throwable $e) {
        $errors[] = sprintf('image %s: %s', $imageView->getFileName(), $e->getMessage());
      }
    }

    $this->entityManager->flush();

    if ($errors !== []) {
      throw new \RuntimeException('Failed to seed some share records: ' . implode('; ', $errors));
    }
  }

  public function down(): void {}

  public function getDescription(): string {
    return 'Seed share records for existing images';
  }
}
