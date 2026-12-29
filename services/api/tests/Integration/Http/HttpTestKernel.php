<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Infrastructure\Kernel;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tests\Integration\Http\Double\NullServerSentEventPublisher;
use Tests\Integration\Http\Double\StubOAuthAdapter;
use Tests\Integration\Http\Double\WriteInterleaver;

class HttpTestKernel extends Kernel implements CompilerPassInterface {
  #[\Override]
  public function getProjectDir(): string {
    return \dirname(__DIR__, 3);
  }

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->setParameter('env(TEST_TOKEN)', 'shared');
    $container->setParameter('test.storage', '%kernel.cache_dir%/storage/%env(TEST_TOKEN)%');
    $container->prependExtensionConfig('framework', [
      'cache' => ['directory' => '%kernel.cache_dir%/pools/%env(TEST_TOKEN)%'],
    ]);
    $container->prependExtensionConfig('doctrine', [
      'dbal' => ['connections' => ['read_model' => ['profiling' => true]]],
    ]);
    $container->register(WriteInterleaver::class)->addTag('doctrine.middleware');
    $container->addCompilerPass($this, PassConfig::TYPE_BEFORE_REMOVING, -1000);
  }

  #[\Override]
  public function process(ContainerBuilder $container): void {
    if ($container->hasDefinition(ResourceAdapterLocator::class)) {
      $container->getDefinition(ResourceAdapterLocator::class)->setPublic(true);
    }

    $publisherId = \Slink\Shared\Infrastructure\Service\MercureServerSentEventPublisher::class;

    if ($container->hasDefinition($publisherId)) {
      $definition = $container->getDefinition($publisherId);
      $definition->setClass(NullServerSentEventPublisher::class);
      $definition->setArguments([]);
    }

    $oauthAdapterId = \Slink\User\Infrastructure\Auth\Oidc\OAuthAdapter::class;

    if ($container->hasDefinition($oauthAdapterId)) {
      $definition = $container->getDefinition($oauthAdapterId);
      $definition->setClass(StubOAuthAdapter::class);
      $definition->setArguments([]);
    }

    if ($container->hasParameter('storage')) {
      /** @var array<string, mixed> $storage */
      $storage = $container->getParameter('storage');
      if (isset($storage['adapter']['local']) && \is_array($storage['adapter']['local'])) {
        $storage['adapter']['local']['dir'] = $container->getParameterBag()->get('env(default:test.storage:TEST_STORAGE)');
      }

      $container->setParameter('storage', $storage);
    }
  }
}
