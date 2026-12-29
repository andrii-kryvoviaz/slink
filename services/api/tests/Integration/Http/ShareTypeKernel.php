<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tests\Integration\Http\Double\VideoResourceAdapter;
use Tests\Integration\Http\Double\VideoShareAdapter;

final class ShareTypeKernel extends HttpTestKernel {
  public const string RESOURCE_ADAPTER = 'tests.share.video.resource';

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(self::RESOURCE_ADAPTER, VideoResourceAdapter::class)
      ->setSynthetic(true)
      ->setPublic(true)
      ->addTag(ResourceAdapterInterface::class, [ResourceAdapterInterface::class => ResourceType::Video->value]);

    $container->register(VideoShareAdapter::class)
      ->addTag(ShareableMetaProviderInterface::class, [ShareableMetaProviderInterface::class => ResourceType::Video->value]);
  }
}
