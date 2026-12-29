<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Application\Boot\BootStatus;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1022')]
final class VideoFormatsEnvTest extends HttpTestCase {
  use RunsBootCommand;

  private const string NAME = 'MEDIA_ALLOWED_VIDEO_FORMATS';

  private string|false $process = false;

  protected function setUp(): void {
    parent::setUp();

    $this->process = \getenv(self::NAME);
  }

  protected function tearDown(): void {
    \putenv($this->process === false ? self::NAME : self::NAME . '=' . $this->process);

    parent::tearDown();
  }

  #[Test]
  #[TestWith([null, 'all'])]
  #[TestWith(['all', 'all'])]
  #[TestWith(['WebM, mp4', 'mp4,webm'])]
  #[TestWith(['mkv, M4V', 'mp4,mkv'])]
  public function theVideoFormatsOfTheEnvironmentAreAnsweredByName(?string $value, string $expected): void {
    $this->install($value);

    self::assertSame([], $this->bootReport()->details(BootStatus::Fail));
    self::assertSame(200, $this->apiRequest('GET', '/api/settings/global', $this->bootAdmin()));
    $media = $this->responsePayload()['media'] ?? null;
    self::assertIsArray($media);
    self::assertSame($expected, $media['allowedVideoFormats'] ?? null);
  }

  #[Test]
  #[TestWith(['', 'At least one allowed format is required'])]
  #[TestWith(['mp4,avi', 'Unknown format "avi"'])]
  public function videoFormatsThatMakeNoSenseFailLoudly(string $value, string $reason): void {
    $this->install($value);
    $message = \sprintf('Invalid environment variable "%s": %s', self::NAME, $reason);

    self::assertSame([$message], $this->bootReport()->details(BootStatus::Fail));
    self::assertSame(500, $this->apiRequest('GET', '/api/settings/public'));
    self::assertSame($message, $this->responsePayload()['error']['message'] ?? null);
  }

  private function install(?string $value): void {
    unset($_ENV[self::NAME], $_SERVER[self::NAME]);
    \putenv(self::NAME);

    if ($value === null) {
      $this->useEnv([]);

      return;
    }

    \putenv(self::NAME . '=' . $value);
    $this->useEnv([self::NAME => $value]);
  }
}
