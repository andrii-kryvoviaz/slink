<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tests\Integration\Http\Double\VideoResourceAdapter;

final class ShareTypeKernel extends HttpTestKernel {
  public const string RESOURCE_ADAPTER = 'tests.share.video.resource';
  public const string SHARE_ADAPTER = 'tests.share.video.adapter';

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(self::RESOURCE_ADAPTER, VideoResourceAdapter::class)
      ->setSynthetic(true)
      ->setPublic(true)
      ->addTag(ResourceAdapterInterface::class, [ResourceAdapterInterface::class => ResourceType::Video->value]);

    $container->register(self::SHARE_ADAPTER, ShareableMetaProviderInterface::class)
      ->setSynthetic(true)
      ->setPublic(true)
      ->addTag(ShareableMetaProviderInterface::class);
  }
}
