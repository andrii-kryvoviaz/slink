<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Aws\S3\S3Client;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\ProviderInterface;
use Slink\Shared\Infrastructure\FileSystem\Store\S3Store;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Service\ResetInterface;

#[AsTaggedItem(StorageProvider::AmazonS3->value)]
final class AmazonS3Storage implements ProviderInterface, ResetInterface {
  private ?AmazonS3StorageSettings $settings = null;
  private ?S3Client $client = null;

  public function __construct(
    private readonly ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function reset(): void {
    $this->settings = null;
    $this->client = null;
  }

  public function store(Area $area): StoreInterface {
    $this->settings ??= AmazonS3StorageSettings::fromConfig($this->configurationProvider);
    $this->client ??= new S3Client($this->settings->toClientConfig());

    return new S3Store($this->client, $this->settings->getBucket(), $this->prefix($area));
  }

  private function prefix(Area $area): string {
    return match ($area) {
      Area::Media => '',
      Area::Cache, Area::Chunks => $area->value,
    };
  }
}
