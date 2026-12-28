<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Aws\S3\S3Client;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\Store\S3Store;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(StorageProvider::AmazonS3->value)]
final class AmazonS3Storage extends AbstractStorage {
  private S3Client $client;
  private AmazonS3StorageSettings $settings;

  function init(ConfigurationProviderInterface $configurationProvider): void {
    $this->settings = AmazonS3StorageSettings::fromConfig($configurationProvider);
    $this->client = new S3Client($this->settings->toClientConfig());
  }

  public function store(Area $area): StoreInterface {
    return new S3Store($this->client, $this->settings->getBucket(), $this->prefix($area));
  }

  private function prefix(Area $area): string {
    return match ($area) {
      Area::Images => '',
      Area::Cache => $this->cacheDir,
    };
  }
}
