<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tests\Integration\Http\Double\VideoShareAdapter;

final class ShareTypeKernel extends HttpTestKernel {
  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(VideoShareAdapter::class)
      ->addTag(ShareableMetaProviderInterface::class, [ShareableMetaProviderInterface::class => ResourceType::Video->value, 'priority' => -1]);
  }
}
