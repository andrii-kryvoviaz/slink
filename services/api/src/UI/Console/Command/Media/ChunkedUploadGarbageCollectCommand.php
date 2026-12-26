<?php

declare(strict_types=1);

namespace UI\Console\Command\Media;

use Ramsey\Uuid\Uuid;
use Slink\Image\Infrastructure\ChunkedUpload\Storage\ChunkStorageInterface;
use Slink\Image\Infrastructure\ChunkedUpload\UploadTokenCodec;
use Slink\Media\Application\Command\UploadMedia\UploadMediaHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(
  name: 'media:chunked-upload:gc',
  aliases: ['image:chunked-upload:gc'],
  description: 'Removes orphaned chunked-upload fragments older than the token TTL plus a grace period'
)]
#[AsCronTask('@hourly')]
final class ChunkedUploadGarbageCollectCommand extends Command {
  private const int DEFAULT_GRACE = 7200;

  public function __construct(
    private readonly ChunkStorageInterface $chunkStorage,
  ) {
    parent::__construct();
  }

  protected function configure(): void {
    $this->addOption('grace', null, InputOption::VALUE_REQUIRED, 'Additional grace period in seconds', (string) self::DEFAULT_GRACE);
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);

    $grace = (int) $input->getOption('grace');
    $cutoff = \time() - UploadTokenCodec::TTL - $grace;

    $deleted = 0;

    foreach ($this->chunkStorage->listUploadIds() as $uploadId) {
      $lastModified = $this->chunkStorage->lastModified($uploadId);

      if ($lastModified === null || $lastModified >= $cutoff) {
        continue;
      }

      $this->chunkStorage->deleteUpload($uploadId);
      $deleted++;
    }

    $io->success(\sprintf('Removed %d orphaned chunked upload(s).', $deleted));

    $this->removeWorkspaces($cutoff);

    return Command::SUCCESS;
  }

  private function removeWorkspaces(int $cutoff): void {
    $filesystem = new Filesystem();
    $prefix = \sys_get_temp_dir() . '/' . UploadMediaHandler::WORKSPACE;

    foreach (\glob($prefix . '*', GLOB_ONLYDIR) ?: [] as $directory) {
      if (\is_link($directory) || !Uuid::isValid(\substr($directory, \strlen($prefix)))) {
        continue;
      }

      $lastModified = @\filemtime($directory);

      if ($lastModified === false || $lastModified >= $cutoff) {
        continue;
      }

      $filesystem->remove($directory);
    }
  }
}
