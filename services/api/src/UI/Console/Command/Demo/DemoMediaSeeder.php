<?php

declare(strict_types=1);

namespace UI\Console\Command\Demo;

use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Application\Command\UploadMedia\UploadMediaCommand;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\HttpFoundation\File\File;

final class DemoMediaSeeder {
  use CommandTrait;

  private const array SUPPORTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tga', 'svg'];

  public function __construct(
    private readonly MediaRepositoryInterface $mediaRepository,
  ) {
  }

  /**
   * @return array<string, MediaView>
   */
  public function seed(ID $userId, string $picturesPath, DemoSeedReport $report): array {
    $images = [];

    foreach ($this->pictureFileNames($picturesPath) as $fileName) {
      $image = $report->attempt($fileName, fn() => $this->ensureImage($userId, $picturesPath . '/' . $fileName, $report));

      if ($image !== null) {
        $images[$fileName] = $image;
      }
    }

    return $images;
  }

  /**
   * @return list<string>
   */
  private function pictureFileNames(string $picturesPath): array {
    $fileNames = array_filter(
      scandir($picturesPath) ?: [],
      fn(string $fileName): bool => $this->isPicture($picturesPath . '/' . $fileName),
    );
    sort($fileNames);

    return $fileNames;
  }

  private function isPicture(string $path): bool {
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    return is_file($path) && in_array($extension, self::SUPPORTED_EXTENSIONS, true);
  }

  private function ensureImage(ID $userId, string $path, DemoSeedReport $report): MediaView {
    $fileName = basename($path);
    $hash = sha1_file($path) ?: throw new \RuntimeException('Unable to hash the picture');
    $existing = $this->mediaRepository->findBySha1Hash($hash, $userId);

    if ($existing !== null) {
      $report->skipped($fileName);

      return $existing;
    }

    $command = new UploadMediaCommand(new File($path), isPublic: true);
    $this->handle($command->withContext(['userId' => $userId->toString()]));
    $report->created($fileName);

    return $this->mediaRepository->oneById($command->getId()->toString());
  }
}
