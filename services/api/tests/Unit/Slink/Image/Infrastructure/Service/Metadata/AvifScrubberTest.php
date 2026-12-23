<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Infrastructure\Service\Metadata;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Slink\Image\Infrastructure\Service\Metadata\AvifScrubber;
use Slink\Image\Infrastructure\Service\Metadata\BinaryFile;

final class AvifScrubberTest extends TestCase {
  private string $source;
  private string $target;

  protected function setUp(): void {
    parent::setUp();

    $this->source = (string) \tempnam(\sys_get_temp_dir(), 'slink_avif_');
    $this->target = $this->source . '.scrubbed';
  }

  protected function tearDown(): void {
    foreach ([$this->source, $this->target] as $path) {
      if (\is_file($path)) {
        \unlink($path);
      }
    }

    parent::tearDown();
  }

  #[Test]
  public function itBlanksMetadataStoredInsideTheMetaBox(): void {
    $scrubbed = $this->scrub($this->meta(offset: 6, length: 6));

    self::assertStringContainsString("pixels\0\0\0\0\0\0", $scrubbed);
    self::assertStringNotContainsString('Exif', $scrubbed);
  }

  #[Test]
  public function itBlanksUserDataAndVendorBoxes(): void {
    $image = $this->box('mdat', 'pixels');
    $scrubbed = $this->scrub(
      $this->box('uuid', 'vendor')
      . $this->box('moov', $this->box('udta', 'place') . $this->box('trak', $this->box('udta', 'author')))
      . $image,
    );

    self::assertSame(
      \bin2hex(
        $this->box('free', \str_repeat("\0", 6))
        . $this->box('moov', $this->box('free', \str_repeat("\0", 5)) . $this->box('trak', $this->box('free', \str_repeat("\0", 6))))
        . $image,
      ),
      \bin2hex($scrubbed),
    );
  }

  #[Test]
  public function itBlanksMetadataThatReachesPastTheFileUpToItsEnd(): void {
    $source = $this->meta(offset: 6, length: 0xFFFF);
    $scrubbed = $this->scrub($source);

    self::assertStringEndsWith("pixels\0\0\0\0\0\0", $scrubbed);
    self::assertSame(\strlen($source), \strlen($scrubbed));
  }

  #[Test]
  public function itKeepsTheImageDataOfACutFile(): void {
    $image = \substr($this->box('mdat', 'pixels'), 0, -2);

    $scrubbed = $this->scrub($this->box('uuid', 'vendor') . $image);

    self::assertSame($image, \substr($scrubbed, -\strlen($image)));
  }

  #[Test]
  public function itRefusesAnUnreasonableNumberOfMetadataBoxes(): void {
    $this->expectException(RuntimeException::class);

    $this->scrub(\str_repeat($this->box('uuid', 'vendor'), 1025));
  }

  private function scrub(string $bytes): string {
    \file_put_contents($this->source, $bytes);

    new AvifScrubber()->scrub(BinaryFile::read($this->source), BinaryFile::create($this->target), null);

    return (string) \file_get_contents($this->target);
  }

  private function meta(int $offset, int $length): string {
    $items = $this->box('iinf', \pack('Nn', 0, 2) . $this->item(1, 'av01') . $this->item(2, 'Exif'));
    $locations = $this->box('iloc', \pack('Nnn', 1 << 24, 0x4400, 2) . $this->location(1, 0, 6) . $this->location(2, $offset, $length));

    return $this->box('meta', \pack('N', 0) . $items . $locations . $this->box('idat', 'pixelssecret'));
  }

  private function item(int $id, string $type): string {
    return $this->box('infe', \pack('Nnn', 2 << 24, $id, 0) . $type . "\0");
  }

  private function location(int $id, int $offset, int $length): string {
    return \pack('nnnnNN', $id, 1, 0, 1, $offset, $length);
  }

  private function box(string $type, string $body): string {
    return \pack('N', 8 + \strlen($body)) . $type . $body;
  }
}
