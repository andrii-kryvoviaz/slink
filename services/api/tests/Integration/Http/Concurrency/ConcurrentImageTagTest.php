<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('sc-1220')]
final class ConcurrentImageTagTest extends ConcurrentRequestTestCase {
  private string $ownerToken = '';
  private string $attachedTagId = '';
  private string $freeTagId = '';
  private string $winnerTagId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('tag-race-owner@local.test', 'tagraceowner', self::PASSWORD);
    $this->ownerToken = $this->login('tagraceowner', self::PASSWORD);
    $this->attachedTagId = $this->createTag($this->ownerToken, 'attached');
    $this->freeTagId = $this->createTag($this->ownerToken, 'free');
    $this->winnerTagId = $this->createTag($this->ownerToken, 'winner');
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function losingTagWrites(): iterable {
    yield 'tag' => ['tag'];
    yield 'untag' => ['untag'];
    yield 'batch change' => ['batch'];
  }

  private function tagPath(string $imageId, string $tagId): string {
    return \sprintf('/api/media/%s/tags/%s', $imageId, $tagId);
  }

  private function performLosingWrite(string $write, string $imageId): int {
    return match ($write) {
      'tag' => $this->apiRequest('POST', $this->tagPath($imageId, $this->freeTagId), $this->ownerToken),
      'untag' => $this->apiRequest('DELETE', $this->tagPath($imageId, $this->attachedTagId), $this->ownerToken),
      'batch' => $this->sendJson('POST', '/api/media/batch/tags', $this->ownerToken, [
        'ids' => [$imageId],
        'remove' => [$this->attachedTagId],
        'add' => [$this->freeTagId],
      ]),
      default => self::fail('Unknown write ' . $write),
    };
  }

  /**
   * @return list<string>
   */
  private function tagNamesOf(string $imageId): array {
    /** @var list<string> $names */
    $names = $this->connection()->fetchFirstColumn(
      'SELECT t.name FROM resource_tag rt JOIN tag t ON t.uuid = rt.tag_id WHERE rt.resource_id = ? ORDER BY t.name',
      [$imageId],
    );

    return $names;
  }

  #[Test]
  #[DataProvider('losingTagWrites')]
  public function aTagWriteOverlappingAnotherTagWriteOnTheSameImageAnswersConflictAndKeepsTheWinnersTags(
    string $write,
  ): void {
    $imageId = $this->uploadImage($this->ownerToken, false);
    self::assertSame(204, $this->apiRequest('POST', $this->tagPath($imageId, $this->attachedTagId), $this->ownerToken));
    $winner = null;

    $this->beforeTheNextFlush(function () use (&$winner, $imageId): void {
      $winner = $this->requestFromAnotherKernel('POST', $this->tagPath($imageId, $this->winnerTagId), $this->ownerToken);
    });

    $status = $this->performLosingWrite($write, $imageId);

    self::assertSame(204, $winner['status'] ?? null, (string) ($winner['body'] ?? ''));
    self::assertSame(409, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame(['attached', 'winner'], $this->tagNamesOf($imageId));
  }
}
