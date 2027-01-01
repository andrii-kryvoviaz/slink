<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Slink\Share\Infrastructure\Service\ShareUrlBuilder;

final class ShareUrlBuilderTest extends TestCase {
  private UrlSignatureInterface $signatureService;
  private ShareUrlBuilder $builder;

  protected function setUp(): void {
    $this->signatureService = $this->createStub(UrlSignatureInterface::class);
    $this->builder = new ShareUrlBuilder($this->signatureService);
  }

  #[Test]
  public function itBuildsUrlWithAllParams(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.jpg';
    $width = 800;
    $height = 600;
    $crop = true;

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->once())
      ->method('sign')
      ->with($imageId, ['width' => $width, 'height' => $height, 'crop' => $crop])
      ->willReturn('test_signature');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant(parameters: ['width' => $width, 'height' => $height, 'crop' => $crop]))->toString();

    $this->assertStringContainsString('/media/test.jpg', $result);
    $this->assertStringContainsString('width=800', $result);
    $this->assertStringContainsString('height=600', $result);
    $this->assertStringContainsString('crop=1', $result);
    $this->assertStringContainsString('s=test_signature', $result);
  }

  #[Test]
  public function itBuildsUrlWithWidthOnly(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.jpg';
    $width = 800;

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->once())
      ->method('sign')
      ->with($imageId, ['width' => $width])
      ->willReturn('test_signature');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant(parameters: ['width' => $width]))->toString();

    $this->assertStringContainsString('width=800', $result);
    $this->assertStringNotContainsString('height=', $result);
    $this->assertStringNotContainsString('crop=', $result);
  }

  #[Test]
  public function itBuildsUrlWithHeightOnly(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.jpg';
    $height = 600;

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->once())
      ->method('sign')
      ->with($imageId, ['height' => $height])
      ->willReturn('test_signature');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant(parameters: ['height' => $height]))->toString();

    $this->assertStringContainsString('height=600', $result);
    $this->assertStringNotContainsString('width=', $result);
  }

  #[Test]
  public function itBuildsUrlWithoutParamsWhenNoneProvided(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.jpg';

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->never())
      ->method('sign');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant())->toString();

    $this->assertEquals('/media/test.jpg', $result);
  }

  #[Test]
  public function itBuildsUrlWithFormatConversion(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.png';

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->never())
      ->method('sign');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant('webp'))->toString();

    $this->assertEquals('/media/test.webp', $result);
  }

  #[Test]
  public function itBuildsUrlWithFormatAndResizeParams(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.gif';
    $width = 800;
    $height = 600;

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->once())
      ->method('sign')
      ->with($imageId, ['width' => $width, 'height' => $height])
      ->willReturn('test_signature');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant('avif', ['width' => $width, 'height' => $height]))->toString();

    $this->assertStringContainsString('/media/test.avif', $result);
    $this->assertStringContainsString('width=800', $result);
    $this->assertStringContainsString('height=600', $result);
    $this->assertStringContainsString('s=test_signature', $result);
  }

  #[Test]
  public function itTreatsOriginalFormatAsNoConversion(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.png';

    $result = $this->builder->buildTargetPath($imageId, $fileName, new Variant('original'))->toString();

    $this->assertEquals('/media/test.png', $result);
  }

  #[Test]
  public function itBuildsUrlWithFilterParam(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.jpg';

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->once())
      ->method('sign')
      ->with($imageId, ['filter' => 'sepia'])
      ->willReturn('test_signature');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant(parameters: ['filter' => 'sepia']))->toString();

    $this->assertStringContainsString('filter=sepia', $result);
    $this->assertStringContainsString('s=test_signature', $result);
  }

  #[Test]
  public function itBuildsUrlWithFilterAndResizeParams(): void {
    $imageId = '12345678-1234-1234-1234-123456789abc';
    $fileName = 'test.jpg';
    $width = 800;

    $signatureService = $this->createMock(UrlSignatureInterface::class);
    $signatureService
      ->expects($this->once())
      ->method('sign')
      ->with($imageId, ['width' => $width, 'filter' => 'noir'])
      ->willReturn('test_signature');

    $builder = new ShareUrlBuilder($signatureService);
    $result = $builder->buildTargetPath($imageId, $fileName, new Variant(parameters: ['width' => $width, 'filter' => 'noir']))->toString();

    $this->assertStringContainsString('width=800', $result);
    $this->assertStringContainsString('filter=noir', $result);
    $this->assertStringContainsString('s=test_signature', $result);
  }
}
