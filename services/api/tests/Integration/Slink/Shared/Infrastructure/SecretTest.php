<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;

final class SecretTest extends KernelTestCase {
  private const string SECRET = 'APP_SECRET';
  private const string FILE = 'APP_SECRET_FILE';

  private string $_file;

  /**
   * @var array<string, array{env: mixed, server: mixed, getenv: string|false}>
   */
  private array $_previous = [];

  protected function setUp(): void {
    foreach ([self::SECRET, self::FILE] as $name) {
      $this->_previous[$name] = [
        'env' => $_ENV[$name] ?? null,
        'server' => $_SERVER[$name] ?? null,
        'getenv' => \getenv($name),
      ];
    }

    $this->_file = \sys_get_temp_dir() . '/slink_app_secret_' . \bin2hex(\random_bytes(6));
    \file_put_contents($this->_file, "  file-secret\n");
  }

  protected function tearDown(): void {
    parent::tearDown();

    foreach ($this->_previous as $name => $previous) {
      $this->restore($name, $previous);
    }

    @\unlink($this->_file);
  }

  #[Test]
  public function itUsesAppSecretWhenSet(): void {
    $this->set(self::SECRET, 'env-secret');
    $this->set(self::FILE, $this->_file);

    self::assertSame('env-secret', $this->resolve());
  }

  #[Test]
  #[DataProvider('blankSecrets')]
  public function itFallsBackToTrimmedSecretFile(?string $secret): void {
    $this->apply(self::SECRET, $secret);
    $this->set(self::FILE, $this->_file);

    self::assertSame('file-secret', $this->resolve());
  }

  #[Test]
  #[DataProvider('missingFiles')]
  public function itThrowsWhenNoSecretIsAvailable(?string $secret, ?string $file): void {
    $this->apply(self::SECRET, $secret);
    $this->apply(self::FILE, $file);

    $this->expectException(EnvNotFoundException::class);

    $this->resolve();
  }

  /**
   * @return iterable<string, array{?string}>
   */
  public static function blankSecrets(): iterable {
    yield 'unset' => [null];
    yield 'empty' => [''];
  }

  /**
   * @return iterable<string, array{?string, ?string}>
   */
  public static function missingFiles(): iterable {
    yield 'both unset' => [null, null];
    yield 'empty secret, file unset' => ['', null];
    yield 'secret unset, file absent' => [null, \sys_get_temp_dir() . '/slink_app_secret_absent'];
  }

  private function resolve(): mixed {
    return static::getContainer()->getParameter('kernel.secret');
  }

  private function apply(string $name, ?string $value): void {
    if ($value === null) {
      $this->unset($name);
      return;
    }

    $this->set($name, $value);
  }

  private function set(string $name, string $value): void {
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
    \putenv($name . '=' . $value);
  }

  private function unset(string $name): void {
    unset($_ENV[$name], $_SERVER[$name]);
    \putenv($name);
  }

  /**
   * @param array{env: mixed, server: mixed, getenv: string|false} $previous
   */
  private function restore(string $name, array $previous): void {
    $this->unset($name);

    if ($previous['env'] !== null) {
      $_ENV[$name] = $previous['env'];
    }

    if ($previous['server'] !== null) {
      $_SERVER[$name] = $previous['server'];
    }

    if ($previous['getenv'] !== false) {
      \putenv($name . '=' . $previous['getenv']);
    }
  }
}
