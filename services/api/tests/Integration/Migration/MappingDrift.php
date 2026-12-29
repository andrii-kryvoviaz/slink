<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;

final readonly class MappingDrift {
  private const string fixture = __DIR__ . '/../../fixtures/migration/mapping-drift.txt';

  /**
   * @return list<string>
   */
  public function differences(KernelInterface $kernel): array {
    $generated = $this->generated($kernel);
    $pinned = $this->pinned();

    $differences = [];

    foreach (\array_values(\array_diff($generated, $pinned)) as $statement) {
      $differences[] = \sprintf('not in the fixture: %s', $statement);
    }

    foreach (\array_values(\array_diff($pinned, $generated)) as $statement) {
      $differences[] = \sprintf('no longer generated: %s', $statement);
    }

    return $differences;
  }

  /**
   * @return list<string>
   */
  private function generated(KernelInterface $kernel): array {
    $application = new Application($kernel);
    $application->setAutoExit(false);
    $output = new BufferedOutput();

    $status = $application->run(
      new ArrayInput([
        'command' => 'doctrine:schema:update',
        '--em' => 'read_model',
        '--dump-sql' => true,
        '--verbose' => true,
        '--no-interaction' => true,
      ]),
      $output,
    );
    $text = $output->fetch();

    if ($status !== 0) {
      throw new \RuntimeException(\sprintf("Schema update dump failed:\n%s", $text));
    }

    $statements = [];

    foreach (\explode("\n", $text) as $line) {
      $line = \trim($line);

      if (\str_ends_with($line, ';')) {
        $statements[] = \rtrim($line, ';');
      }
    }

    return $statements;
  }

  /**
   * @return list<string>
   */
  private function pinned(): array {
    $lines = \file(self::fixture, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);

    if ($lines === false) {
      throw new \RuntimeException(\sprintf('Mapping drift fixture %s is unreadable', self::fixture));
    }

    return $lines;
  }
}
