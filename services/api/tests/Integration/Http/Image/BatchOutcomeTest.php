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
      ['id' => $this->theirs, 'reason' => 'Access denied'],
      ['id' => self::UNKNOWN_ID, 'reason' => 'Resource not found'],
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function detail(string $imageId, string $token): array {
    $detail = $this->read(\sprintf('/api/image/%s/detail', $imageId), $token)['data'];
    self::assertIsArray($detail);

    /** @var array<string, mixed> $detail */
    return $detail;
  }

  #[Test]
  public function visibilityUpdateReportsEachId(): void {
    $this->bootImages();

    $status = $this->sendJson('PATCH', '/api/images/batch', $this->ownerToken, [
      'imageIds' => [$this->own, $this->theirs, self::UNKNOWN_ID],
      'isPublic' => true,
    ]);

    self::assertSame(200, $status);
    self::assertSame(['processed' => [$this->own], 'failed' => $this->refusals()], $this->responsePayload());
    self::assertTrue($this->detail($this->own, $this->ownerToken)['isPublic']);
    self::assertFalse($this->detail($this->theirs, $this->nonOwnerToken)['isPublic']);
  }

  #[Test]
  public function reassignReportsEachId(): void {
    $this->bootImages();
    $tag = $this->createTag($this->ownerToken, 'reassigned');

    $status = $this->sendJson('PUT', '/api/images/batch', $this->ownerToken, [
      'assignments' => [
        $this->own => ['tagIds' => [$tag]],
        $this->theirs => ['tagIds' => [$tag]],
        self::UNKNOWN_ID => ['tagIds' => [$tag]],
      ],
    ]);

    self::assertSame(200, $status);
    self::assertSame(['processed' => [$this->own], 'failed' => $this->refusals()], $this->responsePayload());
    self::assertSame([$tag], \array_column($this->rows(\sprintf('/api/images/%s/tags', $this->own), $this->ownerToken), 'id'));
    self::assertSame([], $this->rows(\sprintf('/api/images/%s/tags', $this->theirs), $this->nonOwnerToken));
  }

  #[Test]
  public function deleteReportsEachId(): void {
    $this->bootImages();

    $status = $this->sendJson('DELETE', '/api/images/batch-delete', $this->ownerToken, [
      'imageIds' => [$this->own, $this->theirs, self::UNKNOWN_ID],
    ]);

    self::assertSame(200, $status);
    self::assertSame(['deleted' => [$this->own], 'failed' => $this->refusals()], $this->responsePayload());
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/image/%s/detail', $this->own), $this->ownerToken));
    self::assertSame($this->theirs, $this->detail($this->theirs, $this->nonOwnerToken)['id']);
  }

  #[Test]
  #[TestWith(['PATCH', '/api/images/batch'])]
  #[TestWith(['PUT', '/api/images/batch'])]
  #[TestWith(['DELETE', '/api/images/batch-delete'])]
  public function guestIsRefused(string $method, string $path): void {
    self::assertSame(401, $this->sendJson($method, $path, null, ['imageIds' => [self::UNKNOWN_ID]]));
  }
}
