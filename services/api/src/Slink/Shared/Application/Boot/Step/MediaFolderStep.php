<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Boot\Step;

use Slink\Media\Domain\Filter\MediaListFilter;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Boot\BootCategory;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootResult;
use Slink\Shared\Application\Boot\BootStepInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 55)]
final readonly class MediaFolderStep implements BootStepInterface {
  private const int SAMPLE = 5;

  public function __construct(
    private ConfigurationProviderInterface $config,
    private MediaRepositoryInterface $mediaRepository,
    private StorageInterface $storage,
  ) {}

  public function label(): string {
    return 'media folder';
  }

  public function category(): BootCategory {
    return BootCategory::Boot;
  }

  public function run(BootContext $context): BootResult {
    if ($this->config->get('storage.provider') !== StorageProvider::Local->value) {
      return BootResult::skipped('storage is not local');
    }

    try {
      return $this->check();
    } catch (\Throwable $failure) {
      return BootResult::warn('could not check the media folder', $failure->getMessage());
    }
  }

  private function check(): BootResult {
    $store = $this->storage->media();
    $probe = Key::of('probe-' . \bin2hex(\random_bytes(6)), 'tmp');

    try {
      $store->write($probe, 'probe');
      $store->delete($probe);
    } catch (\Throwable $failure) {
      return BootResult::warn('cannot write to the media folder, check the folder permissions', $failure->getMessage());
    }

    if ($this->lost()) {
      return BootResult::warn('none of the newest files was found, check the mounted media folder');
    }

    return BootResult::upToDate();
  }

  private function lost(): bool {
    $newest = \array_slice(
      \iterator_to_array($this->mediaRepository->findByFilter(new MediaListFilter(limit: self::SAMPLE)), false),
      0,
      self::SAMPLE,
    );

    if ($newest === []) {
      return false;
    }

    $store = $this->storage->media();

    return !\array_any($newest, static fn (MediaView $media): bool => $store->has($media->key()));
  }
}
