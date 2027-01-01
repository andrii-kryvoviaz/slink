<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\Double\FaultyStorage;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\FaultKernel;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\SwitchesKernels;

#[Group('sc-2348')]
final class PosterQueueTest extends HttpTestCase {
  use DrivesQueues;
  use FakesBinaries;
  use PostsVideos;
  use ReadsPosters;
  use SwitchesKernels;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->useKernel(FaultKernel::class);
    $this->token = $this->actor('owner');
  }

  protected function tearDown(): void {
    FaultyStorage::$failures = 0;
    FaultyStorage::$meanwhile = null;
    static::$class = null;

    parent::tearDown();
  }

  #[Test]
  #[TestWith(['direct', 'clip.mp4', 320, 180])]
  #[TestWith(['chunked', 'clip.webm', 240, 136])]
  public function anUploadStoresTheOriginalAloneAndTheWorkerAddsThePoster(string $way, string $fixture, int $width, int $height): void {
    $id = $this->uploaded($way, $fixture);
    $original = $id . '.' . \pathinfo($fixture, PATHINFO_EXTENSION);

    self::assertSame([$original], $this->filesNamedAfter($id));
    self::assertSame('pending', $this->media($id)['poster'] ?? null);
    self::assertSame(404, $this->fetched('/api/media/' . $id . '.webp'));
    self::assertSame(1, $this->queued('posters'));

    $this->makePosters();

    self::assertSame([$original, $id . '.webp'], $this->filesNamedAfter($id));
    self::assertSame('ready', $this->media($id)['poster'] ?? null);
    $poster = $this->poster($id);
    self::assertSame('webpload_buffer', $poster->get('vips-loader'));
    self::assertSame([$width, $height], [$poster->width, $poster->height]);
    self::assertSame(200, $this->fetched('/api/media/' . $id . '.webp'));
    self::assertSame([0, 0], [$this->queued('posters'), $this->parked()]);
  }

  #[Test]
  #[TestWith(['direct'])]
  #[TestWith(['chunked'])]
  public function aVideoWithoutAUsableFrameIsAcceptedPlaysAndIsTriedOnce(string $way): void {
    $id = $this->uploaded($way, 'frameless.mp4');

    self::assertSame(200, $this->fetched('/api/media/' . $id . '.mp4'));
    self::assertSame('video/mp4', $this->client->getResponse()->headers->get('Content-Type'));

    $this->consume('posters');

    self::assertSame([0, 1], [$this->queued('posters'), $this->parked()]);
    self::assertSame('none', $this->media($id)['poster'] ?? null);
    self::assertSame([$id . '.mp4'], $this->filesNamedAfter($id));
  }

  #[Test]
  #[TestWith(['storage', 1])]
  #[TestWith(['storage', 2])]
  #[TestWith(['ffmpeg', 1])]
  #[TestWith(['output', 2])]
  #[TestWith(['encoder', 1])]
  #[TestWith(['disk', 1])]
  #[TestWith(['quota', 1])]
  #[TestWith(['memory', 1])]
  #[TestWith(['transfer', 1])]
  public function aPosterThatFailsForAPassingReasonIsMadeByALaterTry(string $cause, int $failures): void {
    $id = $this->uploaded('direct', 'clip.mp4');
    $repair = $this->disturb($cause, $failures);

    try {
      foreach (\array_slice([60, 600], 0, $failures) as $delay) {
        $this->tryNow();

        self::assertSame([1, 0], [$this->queued('posters'), $this->parked()]);
        self::assertEqualsWithDelta($delay, $this->delay(), $delay * 0.1 + 1);
        self::assertSame('pending', $this->media($id)['poster'] ?? null);
      }
    } finally {
      $repair();
    }

    $this->tryNow();

    self::assertSame('ready', $this->media($id)['poster'] ?? null);
    self::assertSame([$id . '.mp4', $id . '.webp'], $this->filesNamedAfter($id));
    self::assertSame([0, 0], [$this->queued('posters'), $this->parked()]);
  }

  #[Test]
  public function aPosterThatFailsThreeTimesWaitsInFailedAndARetryMakesIt(): void {
    $id = $this->uploaded('direct', 'clip.mp4');
    FaultyStorage::$failures = 3;

    foreach (\range(1, 3) as $try) {
      self::assertSame(0, $this->parked(), 'Gave up before try ' . $try);
      $this->tryNow();
    }

    self::assertSame([0, 1], [$this->queued('posters'), $this->parked()]);
    self::assertSame(0, FaultyStorage::$failures);
    self::assertSame('none', $this->media($id)['poster'] ?? null);
    self::assertSame([$id . '.mp4'], $this->filesNamedAfter($id));

    $message = $this->connection()->fetchOne("SELECT id FROM messenger_messages WHERE queue_name = 'failed'");
    $this->console([
      'command' => 'messenger:failed:retry',
      'id' => [(string) $message],
      '--force' => true,
    ]);

    self::assertSame('ready', $this->media($id)['poster'] ?? null);
    self::assertSame([$id . '.mp4', $id . '.webp'], $this->filesNamedAfter($id));
    self::assertSame(0, $this->parked());
  }

  #[Test]
  public function aRefusedUploadAndADuplicateQueueNothing(): void {
    $this->uploaded('direct', 'clip.mp4');
    self::assertSame(1, $this->queued('posters'));

    $unreadable = $this->uploadedBytes('not a video', 'broken.mp4', 'video/mp4');
    self::assertSame(422, $this->postVideo($unreadable, $this->token), $this->answer());
    self::assertSame(400, $this->postVideo($this->video('clip.mp4'), $this->token), $this->answer());

    self::assertSame(1, $this->queued('posters'));
  }

  #[Test]
  public function aVideoDeletedBeforeItsPosterIsMadeLeavesNoFile(): void {
    $id = $this->uploaded('direct', 'clip.mp4');
    $this->connection();
    self::assertSame(204, $this->sendJson('DELETE', '/api/media/' . $id, $this->token, ['preserveOnDisk' => false]), $this->answer());

    $this->consume('posters');
    $this->drain('files');

    self::assertSame([], $this->filesNamedAfter($id));
    self::assertSame([0, 0], [$this->queued('posters'), $this->parked()]);
  }

  #[Test]
  public function aVideoDeletedWhileItsPosterIsMadeLeavesNoFile(): void {
    $id = $this->uploaded('direct', 'clip.mp4');
    $deleted = false;
    FaultyStorage::$meanwhile = function () use ($id, &$deleted): void {
      $store = static::getContainer()->get(MediaStoreRepositoryInterface::class);
      self::assertInstanceOf(MediaStoreRepositoryInterface::class, $store);
      $media = $store->get(ID::fromString($id));
      $media->delete();
      $store->store($media);
      $store->flush();
      $this->stores()->media()->delete(Key::parse($id . '.mp4'));
      $this->stores()->media()->delete(Key::parse($id . '.webp'));
      $this->queues()->executeStatement("DELETE FROM message_queue WHERE queue_name = 'files'");
      $deleted = true;
    };

    $this->consume('posters');
    $this->drain('files');

    self::assertTrue($deleted, 'The video was never deleted while its poster was made.');
    self::assertSame([], $this->filesNamedAfter($id));
  }

  #[Test]
  public function aCollectionCoverDrawnBeforeThePosterShowsItOnceItIsReady(): void {
    $video = $this->uploaded('direct', 'red.mp4');
    $collection = $this->createCollection($this->token);
    $this->connection();
    $this->client->request('POST', '/api/media', [], ['image' => $this->greenImage()], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);
    $image = $this->extractId($this->answer());

    foreach ([$image, $video] as $id) {
      $this->added($this->token, $collection, $id);
    }

    self::assertLessThan(0.01, $this->redInCover($collection));

    $this->makePosters();

    self::assertGreaterThan(0.1, $this->redInCover($collection));
  }

  #[Test]
  public function aCollectionCoverSkipsTheVideosThatHaveNoPosterYet(): void {
    $collection = $this->createCollection($this->token);

    foreach (['red.mp4', 'blue.mp4', 'clip.mp4', 'wide.mp4', 'still.mp4'] as $fixture) {
      $this->added($this->token, $collection, $this->uploaded('direct', $fixture));
    }

    self::assertNull($this->coverUrl());
    self::assertSame(404, $this->fetched(\sprintf('/api/collections/%s/cover', $collection)));

    $this->connection();
    $this->client->request('POST', '/api/media', [], ['image' => $this->greenImage()], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);
    $this->added($this->token, $collection, $this->extractId($this->answer()));

    $early = $this->coverUrl();
    self::assertIsString($early);
    self::assertLessThan(0.01, $this->redInCover($collection));

    $this->makePosters();

    self::assertNotSame($early, $this->coverUrl());
    self::assertSame(200, $this->fetched(\sprintf('/api/collections/%s/cover', $collection)));
    self::assertGreaterThan(0.1, self::coverage(VipsImage::newFromBuffer($this->client->getInternalResponse()->getContent()), self::RED));
  }

  private function uploaded(string $way, string $fixture): string {
    $status = match ($way) {
      'direct' => $this->postVideo($this->video($fixture), $this->token),
      'chunked' => $this->postInChunks($fixture, $this->token),
      default => self::fail('Unknown way to upload ' . $way),
    };

    self::assertSame(201, $status, $this->answer());

    return $this->extractId($this->answer());
  }

  private function disturb(string $cause, int $failures): \Closure {
    if ($cause === 'storage') {
      FaultyStorage::$failures = $failures;

      return static function (): void {
      };
    }

    $script = match ($cause) {
      'ffmpeg' => 'kill -9 $$',
      'output' => 'echo "not a picture"',
      'encoder' => 'for target; do :; done; [ "$target" = - ] || echo "not a picture" > "$target"',
      'disk' => 'exit 228',
      'quota' => 'exit 134',
      'memory' => 'exit 244',
      'transfer' => 'exit 251',
      default => self::fail('Unknown cause ' . $cause),
    };
    $directory = $this->binaryFolder();
    $this->fakeBinary($directory, 'ffmpeg', "#!/bin/sh\n" . $script . "\n");
    $path = (string) \getenv('PATH');
    $this->usePath($directory . PATH_SEPARATOR . $path);

    return function () use ($directory, $path): void {
      $this->usePath($path);
      $this->removeFolder($directory);
    };
  }

  private function tryNow(): void {
    $this->connection();
    $this->hasten('posters');
    $this->consume('posters');
    $this->connection();
  }

  private function drain(string $queue): void {
    $this->connection();

    if ($this->queued($queue) > 0) {
      $this->consume($queue);
    }
  }

  private function delay(): int {
    $message = $this->connection()->fetchAssociative("SELECT created_at, available_at FROM message_queue WHERE queue_name = 'posters'");
    self::assertIsArray($message);

    return (int) \strtotime((string) $message['available_at']) - (int) \strtotime((string) $message['created_at']);
  }

  private function parked(): int {
    return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'failed'");
  }

  /**
   * @return array<string, mixed>
   */
  private function media(string $id): array {
    self::assertSame(200, $this->fetched('/api/media/' . $id), $this->answer());
    /** @var array{media: array<string, mixed>} $resource */
    $resource = $this->responsePayload();

    return $resource['media'];
  }

  private function fetched(string $path): int {
    $this->connection();

    return $this->apiRequest('GET', $path, $this->token);
  }

  private function coverUrl(): ?string {
    self::assertSame(200, $this->fetched('/api/collections'), $this->answer());
    /** @var array{data: list<array{collection: array{coverUrl: ?string}}>} $page */
    $page = $this->responsePayload();

    return $page['data'][0]['collection']['coverUrl'];
  }

  private function redInCover(string $collection): float {
    self::assertSame(200, $this->fetched(\sprintf('/api/collections/%s/cover', $collection)));
    $cover = VipsImage::newFromBuffer($this->client->getInternalResponse()->getContent());
    self::assertGreaterThan(0.1, self::coverage($cover, self::GREEN));

    return self::coverage($cover, self::RED);
  }
}
