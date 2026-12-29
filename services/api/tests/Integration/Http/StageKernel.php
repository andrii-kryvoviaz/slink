<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Resource\Domain\Enum\ResourceType;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tests\Integration\Http\Double\StageProbe;

final class StageKernel extends HttpTestKernel {
  private const array probes = [
    'late' => [150, ResourceType::Image],
    'video' => [350, ResourceType::Video],
    'early' => [450, ResourceType::Image],
  ];

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    foreach (self::probes as $name => [$priority, $type]) {
      $container->register('probe.' . $name, StageProbe::class)
        ->setArguments([$name, $type->value])
        ->addTag('slink.media.upload_stage', ['priority' => $priority]);
    }
  }
}
