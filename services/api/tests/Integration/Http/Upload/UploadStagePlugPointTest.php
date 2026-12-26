<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Upload;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\Double\StageProbe;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\StageKernel;

#[Group('sc-1228')]
final class UploadStagePlugPointTest extends HttpTestCase {
  protected static ?string $class = null;

  #[\Override]
  protected static function getKernelClass(): string {
    return StageKernel::class;
  }

  #[Test]
  public function anUploadRunsTheStagesForItsTypeByPhaseAndSkipsTheOthers(): void {
    $this->createUser('stage-owner@local.test', 'stageowner', self::PASSWORD);
    $token = $this->login('stageowner', self::PASSWORD);
    StageProbe::$ran = [];

    self::assertSame(201, $this->uploadImageWithFields($token, []), (string) $this->client->getResponse()->getContent());

    self::assertSame(['early', 'late'], StageProbe::$ran);
  }
}
