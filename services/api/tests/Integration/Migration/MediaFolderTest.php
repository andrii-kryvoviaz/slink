<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20270101210730;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Http\HttpTestCase;

final class MediaFolderTest extends HttpTestCase {
  private string $root = '';

  protected function setUp(): void {
    parent::setUp();

    $this->root = self::$storage . '/folder-' . \bin2hex(\random_bytes(6));
    new Filesystem()->dumpFile($this->root . '/slink/images/old.jpg', 'old');
    $this->runner()->ensureTable();
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->root);

    parent::tearDown();
  }

  #[Test]
  public function theLocalFolderIsRenamedOnceAndKeepsItsFiles(): void {
    $this->useProvider('local');

    $this->runner()->execute($this->migration());

    self::assertSame(['media/old.jpg'], $this->files());
    self::assertSame('old', \file_get_contents($this->root . '/slink/media/old.jpg'));
    self::assertDirectoryDoesNotExist($this->root . '/slink/images');
    self::assertNotContains($this->migration(), $this->runner()->getPending());

    $this->migration()->up();

    self::assertSame(['media/old.jpg'], $this->files());
  }

  #[Test]
  public function theRollbackRestoresTheFormerFolder(): void {
    $this->useProvider('local');
    $this->runner()->execute($this->migration());

    $this->runner()->rollback($this->migration());

    self::assertSame(['images/old.jpg'], $this->files());
    self::assertDirectoryDoesNotExist($this->root . '/slink/media');
    self::assertContains($this->migration(), $this->runner()->getPending());
  }

  #[Test]
  public function aStorageWithoutFoldersIsLeftAlone(): void {
    $this->useProvider('s3');

    $this->runner()->execute($this->migration());

    self::assertSame(['images/old.jpg'], $this->files());
    self::assertNotContains($this->migration(), $this->runner()->getPending());
  }

  private function useProvider(string $provider): void {
    $this->saveSettings('storage', [
      'provider' => $provider,
      'adapter' => [
        'local' => ['dir' => $this->root],
        's3' => ['region' => 'us-east-1', 'bucket' => 'slink', 'key' => 'access-key', 'secret' => 'secret-key'],
      ],
    ]);
  }

  /**
   * @return list<string>
   */
  private function files(): array {
    return \array_map(
      fn (string $file): string => \substr($file, \strlen($this->root . '/slink/')),
      \glob($this->root . '/slink/*/*') ?: [],
    );
  }

  private function migration(): DataMigrationInterface {
    $migration = $this->runner()->findByVersion(Migration20270101210730::class);
    self::assertInstanceOf(DataMigrationInterface::class, $migration);

    return $migration;
  }

  private function runner(): DataMigrationRunner {
    $runner = static::getContainer()->get(DataMigrationRunner::class);
    self::assertInstanceOf(DataMigrationRunner::class, $runner);

    return $runner;
  }
}
