<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Shared\Infrastructure\Kernel;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Tests\Integration\Http\Double\NullServerSentEventPublisher;
use Tests\Integration\Http\Double\RivalImageStore;
use Tests\Integration\Http\Double\StubOAuthAdapter;

final class HttpTestKernel extends Kernel implements CompilerPassInterface {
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
    $container->addCompilerPass($this, PassConfig::TYPE_BEFORE_REMOVING, -1000);
    $container->register(RivalImageStore::class)
      ->setDecoratedService(ImageStoreRepositoryInterface::class)
      ->setArguments([new Reference('.inner')])
      ->setPublic(true);
  }

  #[\Override]
  public function process(ContainerBuilder $container): void {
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
