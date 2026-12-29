<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class BatchOutcomeTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $own = '';
  private string $theirs = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  private function bootImages(): void {
    $this->bootActors();
    $this->own = $this->uploadImage($this->ownerToken, false);
    $this->theirs = $this->uploadImage($this->nonOwnerToken, false);
  }

  /**
   * @return list<array{id: string, reason: string}>
   */
  private function refusals(): array {
    return [
      ['id' => $this->theirs, 'reason' => 'forbidden'],
      ['id' => self::UNKNOWN_ID, 'reason' => 'not_found'],
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function detail(string $imageId, string $token): array {
    $detail = $this->read(\sprintf('/api/media/%s', $imageId), $token);

    /** @var array<string, mixed> $detail */
    return $detail;
  }

  #[Test]
  public function aChangeOfTagsReportsEachId(): void {
    $this->bootImages();
    $tag = $this->createTag($this->ownerToken, 'reassigned');

    $status = $this->sendJson('POST', '/api/media/batch/tags', $this->ownerToken, [
      'ids' => [$this->own, $this->theirs, self::UNKNOWN_ID],
      'add' => [$tag],
    ]);

    self::assertSame(200, $status);
    self::assertSame(['processed' => [$this->own], 'failed' => $this->refusals()], $this->responsePayload());
    self::assertSame([$tag], \array_column($this->rows(\sprintf('/api/media/%s/tags', $this->own), $this->ownerToken), 'id'));
    self::assertSame([], $this->rows(\sprintf('/api/media/%s/tags', $this->theirs), $this->nonOwnerToken));
  }

  #[Test]
  public function deleteReportsEachId(): void {
    $this->bootImages();

    $status = $this->sendJson('POST', '/api/media/batch/delete', $this->ownerToken, [
      'ids' => [$this->own, $this->theirs, self::UNKNOWN_ID],
    ]);

    self::assertSame(200, $status);
    self::assertSame(['processed' => [$this->own], 'failed' => $this->refusals()], $this->responsePayload());
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s', $this->own), $this->ownerToken));
    self::assertSame($this->theirs, $this->detail($this->theirs, $this->nonOwnerToken)['id']);
  }

  #[Test]
  #[TestWith(['/api/media/batch/tags'])]
  #[TestWith(['/api/media/batch/delete'])]
  public function guestIsRefused(string $path): void {
    self::assertSame(401, $this->sendJson('POST', $path, null, ['ids' => [self::UNKNOWN_ID]]));
  }
}
