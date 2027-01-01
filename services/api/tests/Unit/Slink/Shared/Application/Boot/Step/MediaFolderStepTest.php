<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Application\Boot\Step;

use Doctrine\ORM\Tools\Pagination\Paginator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootResult;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\Step\MediaFolderStep;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Infrastructure\FileSystem\Storage\LocalStorage;
use Symfony\Component\Console\Application;
use Symfony\Component\Filesystem\Filesystem;

final class MediaFolderStepTest extends TestCase {
  private string $directory;

  protected function setUp(): void {
    $this->directory = \sys_get_temp_dir() . '/slink-folder-step-' . \bin2hex(\random_bytes(6));
    \mkdir($this->directory . '/slink/media', 0o777, true);
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->directory);
  }

  #[Test]
  public function aFolderHoldingOneOfTheNewestFilesIsUpToDate(): void {
    \file_put_contents($this->directory . '/slink/media/second.png', 'image');

    $result = $this->boot($this->repository('first.png', 'second.png'));

    self::assertSame(BootStatus::UpToDate, $result->status);
    self::assertSame([$this->directory . '/slink/media/second.png'], \glob($this->directory . '/slink/media/*'));
  }

  #[Test]
  public function anEmptyInstallationIsUpToDate(): void {
    self::assertSame(BootStatus::UpToDate, $this->boot($this->repository())->status);
  }

  #[Test]
  public function aFolderHoldingNoneOfTheNewestFilesWarns(): void {
    \file_put_contents($this->directory . '/slink/media/sixth.png', 'image');

    $result = $this->boot($this->repository('a.png', 'b.png', 'c.png', 'd.png', 'e.png', 'sixth.png'));

    self::assertSame(BootStatus::Warn, $result->status);
    self::assertSame('none of the newest files was found, check the mounted media folder', $result->detail);
  }

  #[Test]
  public function aFolderThatCannotBeWrittenWarns(): void {
    \rmdir($this->directory . '/slink/media');
    \file_put_contents($this->directory . '/slink/media', 'not a folder');

    $result = $this->boot($this->repository());

    self::assertSame(BootStatus::Warn, $result->status);
    self::assertSame('cannot write to the media folder, check the folder permissions', $result->detail);
  }

  #[Test]
  public function aNetworkStorageIsNotChecked(): void {
    $repository = $this->createMock(MediaRepositoryInterface::class);
    $repository->expects($this->never())->method('findByFilter');

    self::assertSame(BootStatus::Skipped, $this->boot($repository, 's3')->status);
  }

  #[Test]
  public function aFailingCheckWarnsInsteadOfThrowing(): void {
    $repository = $this->createStub(MediaRepositoryInterface::class);
    $repository->method('findByFilter')->willThrowException(new \RuntimeException('database is locked'));

    $result = $this->boot($repository);

    self::assertSame(BootStatus::Warn, $result->status);
    self::assertSame('could not check the media folder', $result->detail);
  }

  private function boot(MediaRepositoryInterface $repository, string $provider = 'local'): BootResult {
    $config = $this->createStub(ConfigurationProviderInterface::class);
    $config->method('get')->willReturnMap([
      ['storage.provider', $provider],
      ['storage.adapter.local.dir', $this->directory],
    ]);
    $local = new LocalStorage($config);
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('media')->willReturnCallback(static fn () => $local->store(Area::Media));

    return new MediaFolderStep($config, $repository, $storage)->run(new BootContext(new Application()));
  }

  private function repository(string ...$files): MediaRepositoryInterface {
    $media = \array_map(function (string $file): MediaView {
      $view = $this->createStub(MediaView::class);
      $view->method('key')->willReturn(Key::parse($file));

      return $view;
    }, $files);

    $paginator = $this->createStub(Paginator::class);
    $paginator->method('getIterator')->willReturn(new \ArrayIterator($media));

    $repository = $this->createStub(MediaRepositoryInterface::class);
    $repository->method('findByFilter')->willReturn($paginator);

    return $repository;
  }
}
