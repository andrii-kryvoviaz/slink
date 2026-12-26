<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;

#[Group('sc-1212')]
final class MappingDriftTest extends KernelTestCase {
  use MigratesFromBaseline;

  #[Test]
  public function theDriftOfTheMigratedSchemaMatchesTheCommittedDiff(): void {
    $this->head();

    self::assertSame([], new MappingDrift()->differences($this->kernel()));
  }

  #[Test]
  public function aStatementMissingFromTheFixtureIsNamed(): void {
    $head = $this->head();
    $head->executeStatement('CREATE TABLE probe_table (id INTEGER)');

    $differences = new MappingDrift()->differences($this->kernel());

    self::assertStringContainsString('DROP TABLE probe_table', \implode("\n", $differences));
  }

  #[Test]
  public function aPinnedStatementThatNoLongerAppearsIsNamed(): void {
    $this->head();
    $pinned = $this->statements();
    self::assertNotSame([], $pinned);
    $this->schemaUpdate(['--force' => true]);
    self::assertSame([], $this->statements());

    $differences = \implode("\n", new MappingDrift()->differences($this->kernel()));

    foreach ($pinned as $statement) {
      self::assertStringContainsString($statement, $differences);
    }
  }

  private function head(): Connection {
    $this->start(Baseline::empty());

    return $this->migrate();
  }

  private function kernel(): KernelInterface {
    self::assertNotNull(self::$kernel);

    return self::$kernel;
  }

  /**
   * @return list<string>
   */
  private function statements(): array {
    $statements = [];

    foreach (\explode("\n", $this->schemaUpdate(['--dump-sql' => true])) as $line) {
      $line = \trim($line);

      if (\str_ends_with($line, ';')) {
        $statements[] = \rtrim($line, ';');
      }
    }

    return $statements;
  }

  /**
   * @param array<string, bool> $options
   */
  private function schemaUpdate(array $options): string {
    $application = new Application($this->kernel());
    $application->setAutoExit(false);
    $output = new BufferedOutput();

    $status = $application->run(
      new ArrayInput(['command' => 'doctrine:schema:update', '--em' => 'read_model', '--verbose' => true] + $options),
      $output,
    );
    $text = $output->fetch();
    self::assertSame(0, $status, $text);

    return $text;
  }
}
