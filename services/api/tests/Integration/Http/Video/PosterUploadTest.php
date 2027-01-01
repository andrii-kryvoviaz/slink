<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1023')]
final class PosterUploadTest extends HttpTestCase {
  use DrivesQueues;
  use PostsVideos;
  use ReadsPosters;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->token = $this->actor('owner');
  }

  #[Test]
  #[TestWith(['clip.mp4', 320, 180])]
  #[TestWith(['clip.webm', 240, 136])]
  #[TestWith(['clip.mov', 160, 120])]
  #[TestWith(['clip.mkv', 208, 160])]
  public function aVideoIsStoredWithAPosterAsLargeAsItself(string $fixture, int $width, int $height): void {
    $id = $this->storedVideo($fixture, $this->token);

    $this->assertStoredWithPoster($id, \pathinfo($fixture, PATHINFO_EXTENSION), $width, $height);
  }

  #[Test]
  public function aVideoSentInChunksGetsAPosterAndAnImageGetsNone(): void {
    self::assertSame(201, $this->postInChunks('clip.mp4', $this->token), $this->answer());
    $video = $this->extractId($this->answer());

    $this->assertStoredWithPoster($video, 'mp4', 320, 180);

    $image = $this->uploadImage($this->token, false);

    self::assertSame([$image . '.png'], $this->filesNamedAfter($image));
  }

  /**
   * @param list<int> $top
   * @param list<int> $bottom
   */
  #[Test]
  #[TestWith(['sideways90.mp4', 182, 322, self::BLUE, self::RED])]
  #[TestWith(['sideways270.mp4', 182, 322, self::RED, self::BLUE])]
  #[TestWith(['brief.mp4', 322, 182, self::BLUE, self::BLUE])]
  public function thePosterShowsTheFrameAsItIsPlayed(string $fixture, int $width, int $height, array $top, array $bottom): void {
    $id = $this->storedVideo($fixture, $this->token);

    $poster = $this->assertStoredWithPoster($id, 'mp4', $width, $height);

    self::assertEqualsWithDelta($top, \array_slice($poster->getpoint(\intdiv($width, 2), 10), 0, 3), 40);
    self::assertEqualsWithDelta($bottom, \array_slice($poster->getpoint(\intdiv($width, 2), $height - 10), 0, 3), 40);
  }

  #[Test]
  #[TestWith(['anamorphic.mp4', 1024, 576])]
  #[TestWith(['anamorphic90.mp4', 576, 1024])]
  public function aVideoWithWidePixelsIsStoredAndPicturedAsItIsPlayed(string $fixture, int $width, int $height): void {
    $poster = $this->assertStoredWithPoster($this->storedVideo($fixture, $this->token), 'mp4', $width, $height);
    $row = \intdiv($height, 2);
    $column = \intdiv($width, 2);
    $square = [[$column - 90, $row], [$column + 90, $row], [$column, $row - 90], [$column, $row + 90]];
    $around = [[$column - 110, $row], [$column + 110, $row], [$column, $row - 110], [$column, $row + 110]];
    $border = [[5, $row], [$width - 6, $row], [$column, 5], [$column, $height - 6]];

    foreach ([[self::RED, $square], [self::BLUE, $around], [self::GREEN, $border]] as [$colour, $points]) {
      foreach ($points as [$x, $y]) {
        self::assertEqualsWithDelta($colour, \array_slice($poster->getpoint($x, $y), 0, 3), 40, \sprintf('%d x %d', $x, $y));
      }
    }
  }

  #[Test]
  public function aVideoWithPixelsTooWideToBeRealKeepsItsCodedSize(): void {
    $this->assertStoredWithPoster($this->storedVideo('stretched.mp4', $this->token), 'mp4', 320, 180);
  }

  private function assertStoredWithPoster(string $id, string $extension, int $width, int $height): Image {
    $this->makePosters();

    self::assertSame([$id . '.' . $extension, $id . '.webp'], $this->filesNamedAfter($id));

    $this->connection();
    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $this->token), $this->answer());
    /** @var array{media: array{width: int, height: int}} $resource */
    $resource = $this->responsePayload();
    self::assertSame([$width, $height], [$resource['media']['width'], $resource['media']['height']]);

    $poster = $this->poster($id);
    self::assertSame('webpload_buffer', $poster->get('vips-loader'));
    self::assertSame([$width, $height], [$poster->width, $poster->height]);
    $poster->avg();

    return $poster;
  }
}
