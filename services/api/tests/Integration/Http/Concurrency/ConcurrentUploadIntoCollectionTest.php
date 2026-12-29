<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Media\Application\Command\UploadMedia\UploadMediaCommand;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1607')]
final class ConcurrentUploadIntoCollectionTest extends ConcurrentRequestTestCase {
  use ImageFormatFixtures;

  private string $ownerId = '';
  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('upload-race-owner@local.test', 'uploadraceowner', self::PASSWORD);
    $this->ownerToken = $this->login('uploadraceowner', self::PASSWORD);
  }

  /**
   * @return array{status: int, body: string}
   */
  private function uploadFromAnotherKernel(string $collectionId): array {
    $request = Request::create(
      '/api/media',
      'POST',
      ['collectionIds' => [$collectionId]],
      [],
      ['image' => $this->sampleImage()],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );
    $response = $this->independentKernel()->handle($request);

    \ob_start();
    $response->sendContent();
    $body = (string) \ob_get_clean();

    return ['status' => $response->getStatusCode(), 'body' => $body];
  }

  /**
   * @return list<string>
   */
  private function itemIdsOf(string $collectionId): array {
    /** @var list<string> $itemIds */
    $itemIds = $this->connection()->fetchFirstColumn('SELECT resource_id FROM item WHERE root_id = ?', [$collectionId]);
    \sort($itemIds);

    return $itemIds;
  }

  #[Test]
  public function uploadsRunningAtTheSameTimeIntoOneCollectionAllLandInItAndNoneAnswers409(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $overlapping = null;

    $this->beforeTheNextFlush(function () use (&$overlapping, $collectionId): void {
      $overlapping = $this->uploadFromAnotherKernel($collectionId);
    });

    $this->entityManager()->clear();
    $this->client->request(
      'POST',
      '/api/media',
      ['collectionIds' => [$collectionId]],
      ['image' => $this->sampleImage()],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );
    $response = $this->client->getResponse();

    self::assertNotNull($overlapping);
    self::assertSame(201, $overlapping['status'], $overlapping['body']);
    self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

    $firstId = $this->extractId((string) $response->getContent());
    $secondId = $this->extractId($overlapping['body']);
    $expected = [$firstId, $secondId];
    \sort($expected);

    self::assertNotSame($firstId, $secondId);
    self::assertSame($expected, $this->itemIdsOf($collectionId));
  }

  #[Test]
  #[TestWith(['png'])]
  #[TestWith(['tiff'])]
  public function anUploadThatMeetsABusyDatabaseIsRepeatedAndLeavesNoCopyBehind(string $format): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $file = $this->uploadedImage($format);
    $before = $this->temporaryFiles();
    $this->makeTheNextFlushFindTheDatabaseBusy();

    $this->client->request(
      'POST',
      '/api/media',
      ['collectionIds' => [$collectionId]],
      ['file' => $file],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );

    self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
    self::assertCount(1, $this->itemIdsOf($collectionId));
    self::assertSame($before, $this->temporaryFiles());
  }

  #[Test]
  #[TestWith(['png'])]
  #[TestWith(['tiff'])]
  public function anAssembledFileThatMeetsABusyDatabaseIsRepeatedToo(string $format): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $file = new File($this->uploadedImage($format)->getPathname());
    $command = new UploadMediaCommand($file, collectionIds: [$collectionId]);
    $before = $this->temporaryFiles();
    $this->makeTheNextFlushFindTheDatabaseBusy();

    $this->commandBus()->handle($command->withContext(['userId' => $this->ownerId]));

    self::assertSame([$command->getId()->toString()], $this->itemIdsOf($collectionId));
    self::assertSame([], \array_values(\array_diff($this->temporaryFiles(), $before)));
  }

  private function makeTheNextFlushFindTheDatabaseBusy(): void {
    $path = $this->connection()->getParams()['path'] ?? null;
    self::assertIsString($path);

    $this->beforeTheNextFlush(function () use ($path): void {
      $this->connection()->fetchOne('SELECT COUNT(*) FROM media');
      new \PDO('sqlite:' . $path)->exec('UPDATE resource SET views = views + 1');
    });
  }

  /**
   * @return list<string>
   */
  private function temporaryFiles(): array {
    $files = [];

    foreach (Finder::create()->in(\sys_get_temp_dir())->depth(0)->exclude('symfony-lock') as $file) {
      $files[] = $file->getPathname();
    }

    \sort($files);

    return $files;
  }
}
