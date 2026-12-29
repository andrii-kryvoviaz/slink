<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('sc-1225')]
final class MediaNeverImportsImageTest extends TestCase {
  private const array forbidden = ['Slink\\Image\\', 'Slink\\Video\\'];

  #[Test]
  public function noFileOfTheMediaModuleReferencesAKindModule(): void {
    $offenders = [];

    foreach ($this->mediaFiles() as $path => $source) {
      foreach (self::forbidden as $namespace) {
        if (\str_contains(\str_replace('\\\\', '\\', $source), $namespace)) {
          $offenders[] = $path . ' references ' . $namespace;
        }
      }
    }

    self::assertSame([], $offenders);
  }

  #[Test]
  public function theMediaStoreNeverNamesAKind(): void {
    $stores = \array_filter(
      $this->mediaFiles(),
      static fn (string $path): bool => \basename($path) === 'MediaStore.php',
      \ARRAY_FILTER_USE_KEY,
    );

    self::assertCount(1, $stores);
    self::assertDoesNotMatchRegularExpression('/\b(Image|Video)\b/', \implode('', $stores));
  }

  /**
   * @return array<string, string>
   */
  private function mediaFiles(): array {
    $directory = \dirname(__DIR__, 4) . '/src/Slink/Media';
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
    $files = [];

    foreach ($iterator as $file) {
      self::assertInstanceOf(\SplFileInfo::class, $file);
      $files[$file->getPathname()] = (string) \file_get_contents($file->getPathname());
    }

    self::assertNotSame([], $files);

    return $files;
  }
}
