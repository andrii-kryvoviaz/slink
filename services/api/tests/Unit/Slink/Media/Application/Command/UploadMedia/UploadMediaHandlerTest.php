<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\UploadMedia;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageAnalyzer;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Media\Application\Command\UploadMedia\UploadMediaCommand;
use Slink\Media\Application\Command\UploadMedia\UploadMediaHandler;
use Slink\Media\Application\Command\UploadMedia\UploadMediaResult;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPipeline;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

class UploadMediaHandlerTest extends TestCase {
  private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

  private string $folder;

  protected function setUp(): void {
    $this->folder = \sys_get_temp_dir() . '/slink-handler-' . \bin2hex(\random_bytes(6));
    \mkdir($this->folder);
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->folder);
  }

  private function formats(): KnownFormats {
    return new KnownFormats(new ServiceLocator([ImageFormat::class => fn (): ImageAnalyzer => new ImageAnalyzer($this->createStub(ImageInspectorInterface::class))]));
  }

  private function picture(): File {
    $path = $this->folder . '/picture.png';
    \file_put_contents($path, \base64_decode(self::PNG));

    return new File($path);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itRunsPipelineWithContextBuiltFromCommand(): void {
    $pipeline = $this->createMock(UploadPipeline::class);

    $file = $this->picture();
    $imageId = ID::generate();
    $userId = ID::generate();

    $command = $this->createStub(UploadMediaCommand::class);
    $command->method('getFile')->willReturn($file);
    $command->method('getId')->willReturn($imageId);
    $command->method('isPublic')->willReturn(true);
    $command->method('getDescription')->willReturn('A description');
    $command->method('getTagIds')->willReturn([]);
    $command->method('getCollectionIds')->willReturn([]);

    $resolvedContext = $this->createStub(UploadContext::class);
    $resolvedContext->method('key')->willReturn(Key::parse('resolved.webp'));

    $pipeline->expects($this->once())
      ->method('run')
      ->with($this->callback(static function (UploadContext $context) use ($imageId, $userId, $file): bool {
        return $context->id() === $imageId
          && $context->userId() !== null
          && $context->userId()->toString() === $userId->toString()
          && $context->requestedPublic() === true
          && $context->description() === 'A description'
          && $context->type() === ResourceType::Image
          && $context->format() === ImageFormat::PNG
          && $context->file()->getPathname() !== $file->getPathname()
          && $context->file()->getContent() === $file->getContent();
      }))
      ->willReturn($resolvedContext);

    $handler = new UploadMediaHandler($pipeline, $this->formats());

    $result = $handler($command, $userId->toString());

    $this->assertInstanceOf(UploadMediaResult::class, $result);
    $this->assertSame('resolved.webp', $result->getFileName());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itBuildsContextWithNullUserForGuestUpload(): void {
    $pipeline = $this->createMock(UploadPipeline::class);

    $file = $this->picture();

    $command = $this->createStub(UploadMediaCommand::class);
    $command->method('getFile')->willReturn($file);
    $command->method('getId')->willReturn(ID::generate());
    $command->method('isPublic')->willReturn(false);
    $command->method('getDescription')->willReturn('');
    $command->method('getTagIds')->willReturn([]);
    $command->method('getCollectionIds')->willReturn([]);

    $resolvedContext = $this->createStub(UploadContext::class);
    $resolvedContext->method('key')->willReturn(Key::parse('guest.webp'));

    $pipeline->expects($this->once())
      ->method('run')
      ->with($this->callback(static fn(UploadContext $context): bool => $context->userId() === null))
      ->willReturn($resolvedContext);

    $handler = new UploadMediaHandler($pipeline, $this->formats());

    $result = $handler($command);

    $this->assertSame('guest.webp', $result->getFileName());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itKeepsTheGivenFileAndLeavesNothingBesideIt(): void {
    $file = $this->picture();
    $command = $this->createStub(UploadMediaCommand::class);
    $command->method('getFile')->willReturn($file);
    $command->method('getId')->willReturn(ID::generate());

    $resolvedContext = $this->createStub(UploadContext::class);
    $resolvedContext->method('key')->willReturn(Key::parse('converted.jpg'));

    $workspace = '';
    $pipeline = $this->createStub(UploadPipeline::class);
    $pipeline->method('run')->willReturnCallback(static function (UploadContext $context) use ($resolvedContext, &$workspace): UploadContext {
      $workspace = $context->file()->getPath();
      \file_put_contents($workspace . '/converted.jpg', 'converted');
      \file_put_contents($context->file()->getPathname(), 'stripped');

      return $resolvedContext;
    });

    new UploadMediaHandler($pipeline, $this->formats())($command);

    $this->assertSame(['.', '..', 'picture.png'], \scandir($this->folder));
    $this->assertSame(\base64_decode(self::PNG), $file->getContent());
    $this->assertDirectoryDoesNotExist($workspace);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itRejectsAFileOfNoKnownFormat(): void {
    $pipeline = $this->createMock(UploadPipeline::class);
    $pipeline->expects($this->never())->method('run');

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('application/zip');

    $command = $this->createStub(UploadMediaCommand::class);
    $command->method('getFile')->willReturn($file);

    $this->expectException(UnsupportedMediaTypeException::class);

    new UploadMediaHandler($pipeline, $this->formats())($command);
  }
}
