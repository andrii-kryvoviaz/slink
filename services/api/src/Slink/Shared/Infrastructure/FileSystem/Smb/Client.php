<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Smb;

use Icewind\SMB\IServer;
use Icewind\SMB\ISystem;
use Icewind\SMB\Wrapped\Connection;
use Icewind\SMB\Wrapped\Parser;
use RuntimeException;

final readonly class Client implements Reader {
  private const int POLL_MICROSECONDS = 2_000;

  public function __construct(
    private IServer $server,
    private string $share,
    private ISystem $system,
  ) {
  }

  public function slice(string $path, int $offset, int $length): mixed {
    $spool = \tempnam(\sys_get_temp_dir(), 'slink-smb-');

    if ($spool === false) {
      throw new RuntimeException('Unable to create a temporary file');
    }

    try {
      $handle = \fopen($spool, 'r+b');

      if ($handle === false || !\ftruncate($handle, \max(0, $offset))) {
        throw new RuntimeException('Unable to prepare the temporary file');
      }

      $this->resume($path, $spool, $handle, $offset + $length);
      \fseek($handle, $offset);

      return $handle;
    } finally {
      \unlink($spool);
    }
  }

  /**
   * @param resource $handle
   */
  private function resume(string $path, string $spool, mixed $handle, int $end): void {
    $connection = $this->connect();

    try {
      $connection->write(\sprintf('reget %s "%s"', $this->quote($path), $spool));
      \fclose($connection->getInputStream());

      while ($this->size($handle) < $end && $connection->isValid()) {
        \usleep(self::POLL_MICROSECONDS);
      }
    } finally {
      $connection->close();
    }

    if ($this->size($handle) < $end) {
      throw new RuntimeException('Unable to read the requested bytes from the SMB share');
    }
  }

  private function connect(): Connection {
    $binary = $this->system->getSmbclientPath();

    if ($binary === null) {
      throw new RuntimeException('The smbclient binary is not available');
    }

    $auth = $this->server->getAuth();
    $command = \sprintf(
      'exec %s -t %d --authentication-file=%s %s %s',
      $binary,
      $this->server->getOptions()->getTimeout(),
      $this->system->getFD(3),
      $auth->getExtraCommandLineArguments(),
      \escapeshellarg('//' . $this->server->getHost() . '/' . $this->share),
    );

    $connection = new Connection($command, new Parser('UTC'));
    $connection->writeAuthentication($auth->getUsername(), $auth->getPassword());
    $connection->connect();

    return $connection;
  }

  private function quote(string $path): string {
    return '"' . \str_replace(['/', '"'], ['\\', '^"'], \ltrim($path, '/')) . '"';
  }

  /**
   * @param resource $handle
   */
  private function size(mixed $handle): int {
    return \fstat($handle)['size'] ?? 0;
  }
}
