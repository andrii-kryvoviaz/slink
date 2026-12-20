<?php

declare(strict_types=1);

namespace Slink\Tests\Unit\Slink\Shared\Domain\FileSystem\Storage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\FileSystem\Storage\Key;

final class KeyTest extends TestCase {
  private const string UUID = '3f2b8c1e-5a4d-4e6f-9b7a-1c2d3e4f5a6b';

  /**
   * @return iterable<string, array{string}>
   */
  public static function acceptedNames(): iterable {
    foreach (['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'tga', 'heic', 'tif', 'tiff'] as $extension) {
      yield 'image ' . $extension => [self::UUID . '.' . $extension];
    }

    yield 'cache width' => [self::UUID . '-w300.webp'];
    yield 'cache combined' => [self::UUID . '-w300-h200-q80-crop-fwebp.webp'];
    yield 'cache without options' => [self::UUID . '-.png'];

    foreach (['dramatic', 'noir', 'sepia', 'warm', 'cool', 'vivid', 'fade'] as $filter) {
      yield 'cache filter ' . $filter => [self::UUID . '-filter' . $filter . '.jpg'];
    }

    yield 'collection cover' => [self::UUID . '.avif'];
    yield 'branding svg' => ['branding-logo.svg'];
    yield 'branding png' => ['branding-logo.png'];
    yield 'without extension' => ['readme'];
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function rejectedNames(): iterable {
    yield 'nested parent' => ['x/../y.png'];
    yield 'leading parent' => ['../y.png'];
    yield 'double dot' => ['a..png'];
    yield 'hidden' => ['.hidden'];
    yield 'trailing newline' => ["a.png\n"];
    yield 'null byte' => ["a\0.png"];
    yield 'backslash' => ['a\\b.png'];
    yield 'slash' => ['a/b.png'];
    yield 'tilde' => ['~root.png'];
    yield 'colon' => ['a:b.png'];
    yield 'asterisk' => ['a*.png'];
    yield 'multiple dots' => ['a.b.c'];
    yield 'empty' => [''];
    yield 'too long' => [str_repeat('a', 252) . '.png'];
  }

  #[Test]
  #[DataProvider('acceptedNames')]
  public function itAcceptsPlainNames(string $name): void {
    $this->assertSame($name, Key::parse($name)->toString());
  }

  #[Test]
  #[DataProvider('rejectedNames')]
  public function itRejectsNamesWithPathParts(string $name): void {
    $this->expectException(InvalidValueObjectException::class);

    Key::parse($name);
  }

  #[Test]
  public function itAcceptsNameOfMaximumLength(): void {
    $name = str_repeat('a', 251) . '.png';

    $this->assertSame($name, Key::parse($name)->toString());
  }

  #[Test]
  public function itBuildsFromStemAndExtension(): void {
    $this->assertSame('photo.png', Key::of('photo', 'png')->toString());
  }

  #[Test]
  public function itRejectsStemWithSeparator(): void {
    $this->expectException(InvalidValueObjectException::class);

    Key::of('../photo', 'png');
  }

  #[Test]
  public function itSplitsStemAndExtension(): void {
    $key = Key::parse(self::UUID . '.jpg');

    $this->assertSame(self::UUID, $key->stem());
    $this->assertSame('jpg', $key->extension());
  }

  #[Test]
  public function itBuildsVariantWithSameExtension(): void {
    $this->assertSame('photo-w300.png', Key::parse('photo.png')->variant('w300')->toString());
  }

  #[Test]
  public function itBuildsVariantWithNewExtension(): void {
    $this->assertSame('photo-w300.webp', Key::parse('photo.png')->variant('w300', 'webp')->toString());
  }

  #[Test]
  public function itRejectsVariantTagWithSeparator(): void {
    $this->expectException(InvalidValueObjectException::class);

    Key::parse('photo.png')->variant('../x');
  }

  #[Test]
  public function itBuildsPrefix(): void {
    $this->assertSame('photo-', Key::parse('photo.png')->prefix());
  }
}
