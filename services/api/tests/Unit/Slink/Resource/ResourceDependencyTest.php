<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResourceDependencyTest extends TestCase {
  private const array ALLOWED = ['Resource', 'Shared', 'User', 'Tag'];

  #[Test]
  public function resourceUsesOnlySharedUserAndTag(): void {
    $offenders = [];

    foreach (self::files() as $path => $source) {
      \preg_match_all('/\bSlink\\\\(\w+)/', \str_replace('\\\\', '\\', $source), $matches);

      foreach (\array_diff(\array_unique($matches[1]), self::ALLOWED) as $module) {
        $offenders[] = $path . ' uses ' . $module;
      }
    }

    self::assertSame([], $offenders);
  }

  /**
   * @return array<string, string>
   */
  private static function files(): array {
    $directory = \dirname(__DIR__, 4) . '/src/Slink/Resource';
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
    $files = [];

    foreach ($iterator as $file) {
      self::assertInstanceOf(\SplFileInfo::class, $file);

      if ($file->getExtension() === 'php') {
        $files[$file->getPathname()] = (string) \file_get_contents($file->getPathname());
      }
    }

    self::assertNotSame([], $files);

    return $files;
  }
}
