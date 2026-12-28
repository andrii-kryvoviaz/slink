<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Service\Upload\UploadGuard;
use Slink\Media\Domain\Exception\FileTooLargeException;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Policy\UploadPolicy;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Upload;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class UploadGuardTest extends TestCase {
  #[Test]
  public function itAsksEveryPolicyAboutTheUpload(): void {
    $upload = new Upload(ImageFormat::JPEG, 'image/jpg', 1024);

    $first = $this->createMock(UploadPolicy::class);
    $first->expects($this->once())->method('check')->with($upload);

    $second = $this->createMock(UploadPolicy::class);
    $second->expects($this->once())->method('check')->with($upload);

    $this->guard($first, $second)->check('image/jpg', 1024);
  }

  #[Test]
  public function itStopsAtTheFirstRefusal(): void {
    $refusal = new FileTooLargeException('1k');

    $first = $this->createStub(UploadPolicy::class);
    $first->method('check')->willThrowException($refusal);

    $second = $this->createMock(UploadPolicy::class);
    $second->expects($this->never())->method('check');

    $this->expectExceptionObject($refusal);

    $this->guard($first, $second)->check('image/png', 2048);
  }

  #[Test]
  #[TestWith(['application/zip'])]
  #[TestWith([null])]
  public function itRefusesAnUnknownTypeBeforeAnyPolicy(?string $mimeType): void {
    $policy = $this->createMock(UploadPolicy::class);
    $policy->expects($this->never())->method('check');

    $this->expectException(UnsupportedMediaTypeException::class);

    $this->guard($policy)->check($mimeType, 1024);
  }

  private function guard(UploadPolicy ...$policies): UploadGuard {
    $analyzers = new ServiceLocator([
      ImageFormat::class => fn (): MediaAnalyzerInterface => $this->createStub(MediaAnalyzerInterface::class),
    ]);

    return new UploadGuard($policies, new KnownFormats($analyzers));
  }
}
