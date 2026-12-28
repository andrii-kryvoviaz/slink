<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Policy;

use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Exception\FileTooLargeException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Policy\SizePolicy;
use Slink\Media\Domain\ValueObject\Upload;
use Tests\Support\MemoryProvider;

final class SizePolicyTest extends TestCase {
  private const int LIMIT = 15 * 1024 * 1024;

  private SizePolicy $policy;

  protected function setUp(): void {
    $this->policy = new SizePolicy(new MemoryProvider(['media.maxSize' => '15M']));
  }

  #[Test]
  #[DoesNotPerformAssertions]
  public function itAcceptsAFileAtTheLimit(): void {
    $this->policy->check($this->upload(self::LIMIT));
  }

  #[Test]
  public function itRefusesAFileOneByteOverTheLimit(): void {
    $this->expectException(FileTooLargeException::class);
    $this->expectExceptionMessageIs('The file is too large. Allowed maximum size is 15M.');

    $this->policy->check($this->upload(self::LIMIT + 1));
  }

  private function upload(int $size): Upload {
    return new Upload(ImageFormat::PNG, 'image/png', $size);
  }
}
