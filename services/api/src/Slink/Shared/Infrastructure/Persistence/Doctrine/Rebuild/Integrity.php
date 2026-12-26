<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild;

use Doctrine\DBAL\Schema\Schema;

trait Integrity {
  private int $revision = 0;

  #[\Override]
  public function preUp(Schema $schema): void {
    $this->revision = $this->revision();
  }

  #[\Override]
  public function postUp(Schema $schema): void {
    if ($this->rebuilt()) {
      $this->verify();
    }
  }

  private function rebuilt(): bool {
    return $this->revision() !== $this->revision;
  }

  private function verify(): void {
    $violations = $this->connection->fetchAllAssociative('PRAGMA foreign_key_check');

    $this->abortIf(
      $violations !== [],
      \sprintf('%d foreign key violations remain after the table rebuild', \count($violations)),
    );
  }

  private function revision(): int {
    return (int) $this->connection->fetchOne('PRAGMA main.schema_version');
  }
}
