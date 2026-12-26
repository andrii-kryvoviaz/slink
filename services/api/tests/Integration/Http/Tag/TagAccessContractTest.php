<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class TagAccessContractTest extends HttpTestCase {
  use DrivesContracts;

  private const array TAG_KEYS = [
    'id', 'name', 'path', 'createdAt', 'updatedAt', 'isRoot', 'depth', 'imageCount', 'childCount',
  ];

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $tag = '';
  private string $image = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  private function bootTag(): void {
    $this->bootActors();
    $this->tag = $this->createTag($this->ownerToken, 'alpha');
    $this->image = $this->uploadImage($this->ownerToken, false);
  }

  private function imageTag(): string {
    return \sprintf('/api/images/%s/tags/%s', $this->image, $this->tag);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function imageTags(): array {
    return $this->rows(\sprintf('/api/images/%s/tags', $this->image), $this->ownerToken);
  }

  #[Test]
  public function imageTagsAreListedToTheOwnerOnly(): void {
    $this->bootTag();
    self::assertSame(204, $this->sendJson('POST', $this->imageTag(), $this->ownerToken));

    $rows = $this->imageTags();

    self::assertCount(1, $rows);
    self::assertSame(self::TAG_KEYS, \array_keys($rows[0]));
    self::assertSame($this->tag, $rows[0]['id']);
    self::assertSame('#alpha', $rows[0]['path']);
    self::assertSame(400, $this->sendJson('GET', \sprintf('/api/images/%s/tags', $this->image), $this->nonOwnerToken));
    self::assertSame(401, $this->sendJson('GET', \sprintf('/api/images/%s/tags', $this->image)));
  }

  #[Test]
  public function onlyTheOwnerTagsAndUntagsAnImage(): void {
    $this->bootTag();

    self::assertSame(401, $this->sendJson('POST', $this->imageTag()));
    self::assertSame(400, $this->sendJson('POST', $this->imageTag(), $this->nonOwnerToken));
    self::assertSame([], $this->imageTags());
    self::assertSame(204, $this->sendJson('POST', $this->imageTag(), $this->ownerToken));
    self::assertSame(401, $this->sendJson('DELETE', $this->imageTag()));
    self::assertSame(400, $this->sendJson('DELETE', $this->imageTag(), $this->nonOwnerToken));
    self::assertCount(1, $this->imageTags());
    self::assertSame(204, $this->sendJson('DELETE', $this->imageTag(), $this->ownerToken));
    self::assertSame([], $this->imageTags());
  }

  #[Test]
  public function onlyTheOwnerReadsAndDeletesATag(): void {
    $this->bootTag();
    $path = '/api/tags/' . $this->tag;

    self::assertSame(401, $this->sendJson('GET', $path));
    self::assertSame(400, $this->sendJson('GET', $path, $this->nonOwnerToken));
    self::assertSame(401, $this->sendJson('DELETE', $path));
    self::assertSame(400, $this->sendJson('DELETE', $path, $this->nonOwnerToken));

    $tag = $this->read($path, $this->ownerToken)['data'];

    self::assertIsArray($tag);
    self::assertSame(self::TAG_KEYS, \array_keys($tag));
  }

  #[Test]
  public function onlyTheOwnerMovesATag(): void {
    $this->bootTag();
    $body = ['id' => $this->tag, 'newParentId' => null];

    self::assertSame(401, $this->sendJson('PATCH', '/api/tags/move', null, $body));
    self::assertSame(400, $this->sendJson('PATCH', '/api/tags/move', $this->nonOwnerToken, $body));
  }

  #[Test]
  public function movingARootTagToRootIsRejectedAsADuplicate(): void {
    $this->bootTag();

    $status = $this->sendJson('PATCH', '/api/tags/move', $this->ownerToken, ['id' => $this->tag, 'newParentId' => null]);

    self::assertSame(400, $status);
    self::assertSame(['name'], $this->violatedProperties());
  }

  #[Test]
  public function listAndExistsAnswerForTheCallersTagsOnly(): void {
    $this->bootTag();

    self::assertSame(['exists' => true], $this->read('/api/tags/exists', $this->ownerToken));
    self::assertSame(['exists' => false], $this->read('/api/tags/exists', $this->nonOwnerToken));
    self::assertSame([], $this->rows('/api/tags', $this->nonOwnerToken));
  }

  #[Test]
  #[TestWith(['GET', '/api/tags'])]
  #[TestWith(['GET', '/api/tags/exists'])]
  #[TestWith(['POST', '/api/tags'])]
  public function guestIsRefused(string $method, string $path): void {
    self::assertSame(401, $this->sendJson($method, $path));
  }
}
