<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Archive;

use function Symfony\Component\String\u;

final readonly class ArchiveName {
  private string $name;

  public function __construct(string $name, ArchiveFormat $format) {
    $name = str_replace(['/', '\\'], '-', $name);
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
    $name = trim($name);
    $this->name = sprintf('%s.%s', $name === '' ? 'collection' : $name, $format->extension());
  }

  public function value(): string {
    return $this->name;
  }

  public function fallback(): string {
    $fallback = u($this->name)->ascii()->toString();
    $fallback = str_replace('%', '-', $fallback);
    $fallback = preg_replace('/[^\x20-\x7e]/', '', $fallback) ?? '';

    return $fallback !== '' ? $fallback : 'collection';
  }
}
