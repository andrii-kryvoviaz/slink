<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1023')]
final class PosterFrameTest extends HttpTestCase {
  use DrivesQueues;
  use PostsVideos;
  use ReadsPosters;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->token = $this->actor('owner');
  }

  #[Test]
  #[TestWith(['opening.mp4'], 'a black opening and a flash at a tenth of the length')]
  #[TestWith(['still.mp4'], 'a single frame')]
  #[TestWith(['soundtrack.mp4'], 'sound that goes on after the last frame')]
  #[TestWith(['tracks.mp4'], 'a larger second track marked as default')]
  public function thePosterShowsTheBlueFrameOfTheVideo(string $fixture): void {
    $id = $this->storedVideo($fixture, $this->token);
    $this->makePosters();

    self::assertSame([$id . '.mp4', $id . '.webp'], $this->filesNamedAfter($id));
    $poster = $this->poster($id);
    self::assertSame([322, 182], [$poster->width, $poster->height]);
    self::assertEqualsWithDelta(self::BLUE, \array_slice($poster->getpoint(161, 91), 0, 3), 40);
  }

  #[Test]
  public function thePosterIsAsLargeAsAVideoWhoseFramesChangeSize(): void {
    $id = $this->storedVideo('resized.webm', $this->token);
    $this->makePosters();

    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $this->token), $this->answer());
    /** @var array{media: array{width: int, height: int}} $resource */
    $resource = $this->responsePayload();
    self::assertSame([320, 180], [$resource['media']['width'], $resource['media']['height']]);
    $poster = $this->poster($id);
    self::assertSame([320, 180], [$poster->width, $poster->height]);
    self::assertEqualsWithDelta(self::BLUE, \array_slice($poster->getpoint(160, 90), 0, 3), 40);
  }
}
