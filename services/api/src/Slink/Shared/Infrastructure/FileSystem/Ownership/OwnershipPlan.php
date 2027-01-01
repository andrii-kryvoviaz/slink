<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Ownership;

use Slink\Shared\Domain\FileSystem\Storage\Area;

final readonly class OwnershipPlan {
  /**
   * @param list<OwnershipEntry> $entries
   */
  private function __construct(
    private array $entries,
  ) {
  }

  public static function fromStoragePaths(string $appDir, string $apiVarDir, string $dataDir, string $runDir): self {
    $media = $appDir . '/' . Area::Media->path();

    return new self([
      new OwnershipEntry(path: $appDir, owner: 'slink', group: 'slink', recursive: true),
      new OwnershipEntry(path: $appDir . '/var/data', owner: 'www-data', group: 'slink'),
      new OwnershipEntry(path: $apiVarDir, owner: 'www-data', group: 'slink', recursive: true),
      new OwnershipEntry(path: $appDir . '/var/data/*.db*', owner: 'www-data', group: 'www-data', mode: 0o660, optional: true, glob: true),
      new OwnershipEntry(path: $dataDir, owner: 'slink', group: 'slink'),
      new OwnershipEntry(path: $dataDir . '/caddy', owner: 'www-data', group: 'slink', recursive: true),
      new OwnershipEntry(path: $dataDir . '/redis', owner: 'redis', group: 'slink', recursive: true),
      new OwnershipEntry(path: $media, owner: 'www-data', group: 'slink', recursive: true),
      new OwnershipEntry(path: $appDir . '/slink/cache', owner: 'www-data', group: 'slink', recursive: true, optional: true),
      new OwnershipEntry(path: $appDir . '/slink/chunks', owner: 'www-data', group: 'slink', recursive: true, optional: true),
      new OwnershipEntry(path: $dataDir, mode: 0o2771),
      new OwnershipEntry(path: $dataDir . '/caddy', mode: 0o2770, fileMode: 0o660, recursive: true),
      new OwnershipEntry(path: $dataDir . '/redis', mode: 0o2770, fileMode: 0o660, recursive: true),
      new OwnershipEntry(path: $appDir . '/var/data', mode: 0o770),
      new OwnershipEntry(path: $appDir . '/slink', mode: 0o2770),
      new OwnershipEntry(path: $media, mode: 0o2770, fileMode: 0o660, recursive: true),
      new OwnershipEntry(path: $appDir . '/slink/cache', mode: 0o2770, fileMode: 0o660, recursive: true, optional: true),
      new OwnershipEntry(path: $appDir . '/slink/chunks', mode: 0o2770, fileMode: 0o660, recursive: true, optional: true),
      new OwnershipEntry(path: $apiVarDir . '/cache/prod', mode: 0o2770, optional: true),
      new OwnershipEntry(path: $appDir . '/var/data/keys', mode: 0o750),
      new OwnershipEntry(path: $appDir . '/var/data/keys/private.pem', mode: 0o640, optional: true),
      new OwnershipEntry(path: $appDir . '/var/data/keys/passphrase', mode: 0o640, optional: true),
      new OwnershipEntry(path: $runDir, owner: 'root', group: 'root'),
    ]);
  }

  /**
   * @return list<OwnershipEntry>
   */
  public function getEntries(): array {
    return $this->entries;
  }
}
