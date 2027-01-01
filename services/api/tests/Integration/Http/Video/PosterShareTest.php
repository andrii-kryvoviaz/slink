<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1691')]
final class PosterShareTest extends HttpTestCase {
  use SharesVideos;

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->bootOwner();
  }

  #[Test]
  #[TestWith(['avif', 'image/avif'])]
  #[TestWith(['jpeg', 'image/jpeg'])]
  #[TestWith(['gif', 'image/gif'])]
  #[TestWith(['bmp', 'image/bmp'])]
  public function aShareOfThePosterInAnyImageFormatOpensThatFormatOnly(string $format, string $contentType): void {
    $id = $this->video();
    $this->published($id, '?format=' . $format);

    $this->assertServes($contentType, \sprintf('/api/media/%s.%s', $id, $format));

    foreach (['.mp4', '.webp', '.jpg', '.png', ''] as $suffix) {
      self::assertSame(404, $this->ask('GET', '/api/media/' . $id . $suffix), $suffix);
    }
  }
}
