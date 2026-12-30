<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Share\Domain\ValueObject\TargetPath;

#[Group('sc-1231')]
final class TargetPathTest extends TestCase {
  #[Test]
  #[TestWith(['/image/photo.jpg', true, 'jpg', null])]
  #[TestWith(['/media/photo.webp?width=300&crop=1&s=abc', false, 'webp', 'abc'])]
  #[TestWith(['/media/photo.jpg?s=abc&width=300', false, 'jpg', 'abc'])]
  #[TestWith(['/media/photo.jpg?width=300', false, 'jpg', null])]
  #[TestWith(['/media/photo.jpg?width=300&s=', false, 'jpg', null])]
  #[TestWith(['/media/photo.jpg?s[]=abc', false, 'jpg', null])]
  #[TestWith(['/media/photo?format=.png', false, '', null])]
  #[TestWith(['/collection/550e8400-e29b-41d4-a716-446655440000', true, '', null])]
  public function itReadsTheFormatAndTheSignature(string $path, bool $isPlain, string $extension, ?string $signature): void {
    $target = TargetPath::fromString($path);

    self::assertSame($isPlain, $target->isPlain());
    self::assertSame($extension, $target->extension());
    self::assertSame($signature, $target->signature());
  }

  /**
   * @param array<string, int|string> $parameters
   */
  #[Test]
  #[TestWith(['/media/photo.jpg', 'jpg', []])]
  #[TestWith(['/media/photo.webp?width=300&height=0&crop=1&filter=cool&s=abc', 'webp', ['width' => 300, 'height' => 0, 'crop' => 1, 'filter' => 'cool']])]
  #[TestWith(['/image/photo.JPG?s=abc&width=-5', 'JPG', ['width' => -5]])]
  #[TestWith(['/media/photo.jpg?width=wide&filter=none&height[]=3', 'jpg', ['width' => 'wide', 'filter' => 'none']])]
  #[TestWith(['/media/photo.a/b?width=300', null, ['width' => 300]])]
  #[TestWith(['/media/photo.png#x', null, []])]
  #[TestWith(["/media/photo.png\n", null, []])]
  #[TestWith(['/collection/550e8400-e29b-41d4-a716-446655440000', null, []])]
  public function itReadsTheVariantOfAnyStoredAddress(string $path, ?string $extension, array $parameters): void {
    $variant = TargetPath::fromString($path)->variant();

    self::assertSame($extension, $variant->extension);
    self::assertSame($parameters, $variant->parameters);
  }
}
