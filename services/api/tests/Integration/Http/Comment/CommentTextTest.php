<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Comment;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Slink\Comment\Domain\Repository\CommentStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261223195847;
use Slink\Shared\Infrastructure\Service\MercureServerSentEventPublisher;
use Tests\Integration\Http\Double\RecordingFeedPublisher;
use Tests\Integration\Http\HttpTestCase;

final class CommentTextTest extends HttpTestCase {
  private const string TEXT = 'Don\'t <b>"x"</b> &lt; &amp;';

  private RecordingFeedPublisher $publisher;
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $imageId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->publisher = new RecordingFeedPublisher();
    static::getContainer()->set(MercureServerSentEventPublisher::class, $this->publisher);
    $this->setAccessSettings([]);
    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
    $this->imageId = $this->uploadImage($this->ownerToken, true);
  }

  #[Test]
  public function commentIsReturnedExactlyAsTyped(): void {
    $parentId = $this->postComment($this->ownerToken, $this->imageId, self::TEXT);
    $this->postComment($this->nonOwnerToken, $this->imageId, self::TEXT, $parentId);

    $comments = \array_column($this->fetchComments($this->imageId, $this->ownerToken), null, 'id');
    $reply = \array_find($comments, static fn(array $comment): bool => $comment['id'] !== $parentId);

    self::assertIsArray($reply);
    self::assertIsArray($reply['referencedComment']);
    $this->assertTyped($comments[$parentId]);
    $this->assertTyped($reply);
    $this->assertTyped($reply['referencedComment']);
  }

  #[Test]
  public function notificationCarriesTheTextAsTyped(): void {
    $parentId = $this->postComment($this->ownerToken, $this->imageId, self::TEXT);
    $this->postComment($this->nonOwnerToken, $this->imageId, self::TEXT, $parentId);

    self::assertSame(200, $this->apiRequest('GET', '/api/notifications', $this->ownerToken));
    /** @var list<array{type: string, relatedComment: array<string, mixed>}> $notifications */
    $notifications = $this->responsePayload()['data'];
    $reply = \array_find($notifications, static fn(array $item): bool => $item['type'] === 'comment_reply');

    self::assertNotNull($reply);
    self::assertIsArray($reply['relatedComment']['referencedComment']);
    $this->assertTyped($reply['relatedComment']);
    $this->assertTyped($reply['relatedComment']['referencedComment']);
  }

  #[Test]
  public function liveUpdatesCarryTheTextAsTyped(): void {
    $commentId = $this->postComment($this->ownerToken, $this->imageId, self::TEXT);
    $this->edit($commentId, self::TEXT . ' edited');

    $events = \array_values(\array_filter(
      \array_column($this->publisher->messages, 'data'),
      static fn(array $data): bool => isset($data['comment']),
    ));

    self::assertCount(2, $events);
    self::assertIsArray($events[0]['comment']);
    self::assertIsArray($events[1]['comment']);
    $this->assertTyped($events[0]['comment']);
    $this->assertTyped($events[1]['comment'], self::TEXT . ' edited');
  }

  #[Test]
  public function deletedCommentHidesItsText(): void {
    $parentId = $this->postComment($this->ownerToken, $this->imageId, 'owner original words');
    $this->postComment($this->nonOwnerToken, $this->imageId, 'reply', $parentId);
    self::assertSame(204, $this->apiRequest('DELETE', $this->commentPath($parentId), $this->ownerToken));

    $comments = \array_column($this->fetchComments($this->imageId, $this->ownerToken), null, 'id');
    $reply = \array_find($comments, static fn(array $comment): bool => $comment['id'] !== $parentId);

    self::assertStringNotContainsString('owner original words', (string) $this->client->getResponse()->getContent());
    self::assertIsArray($reply);
    self::assertIsArray($reply['referencedComment']);
    $this->assertTyped($comments[$parentId], '[deleted]');
    $this->assertTyped($reply['referencedComment'], '[deleted]');
  }

  #[Test]
  public function commentsStoredEscapedAreReadAsTypedAfterTheUpgrade(): void {
    $commentId = $this->postComment($this->ownerToken, $this->imageId, self::TEXT);
    $this->storeAsReleased($commentId);
    self::assertNotSame(self::TEXT, $this->storedText($commentId));

    $this->upgradeFromTheRelease();
    self::assertSame(self::TEXT, $this->reload($commentId));

    $this->edit($commentId, self::TEXT . ' edited');
    self::assertSame(self::TEXT . ' edited', $this->reload($commentId));
  }

  #[Test]
  public function entitiesTypedByTheAuthorSurviveReloadAndEdit(): void {
    $commentId = $this->postComment($this->ownerToken, $this->imageId, '&lt;');
    self::assertSame('&lt;', $this->reload($commentId));

    $this->edit($commentId, '&amp;lt;');
    self::assertSame('&amp;lt;', $this->reload($commentId));
  }

  /**
   * @param array<array-key, mixed> $comment
   */
  private function assertTyped(array $comment, string $text = self::TEXT): void {
    self::assertSame($text, $comment['text'] ?? null);
    self::assertArrayNotHasKey('content', $comment);
    self::assertArrayNotHasKey('displayContent', $comment);
  }

  private function edit(string $commentId, string $text): void {
    self::assertSame(204, $this->apiRequest(
      'PATCH',
      $this->commentPath($commentId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['content' => $text], JSON_THROW_ON_ERROR),
    ));
  }

  private function reload(string $commentId): string {
    /** @var CommentStoreRepositoryInterface $store */
    $store = static::getContainer()->get(CommentStoreRepositoryInterface::class);

    return $store->get(ID::fromString($commentId))->getContent()->toString();
  }

  private function storeAsReleased(string $commentId): void {
    $rewritten = $this->connection()->update(
      'comment',
      ['content' => \htmlspecialchars($this->storedText($commentId), ENT_QUOTES | ENT_HTML5)],
      ['uuid' => $commentId],
    );

    self::assertSame(1, $rewritten);
  }

  private function upgradeFromTheRelease(): void {
    $migration = new Version20261223195847($this->connection(), new NullLogger());
    $migration->up(new Schema());

    foreach ($migration->getSql() as $query) {
      if (\str_contains($query->getStatement(), '"comment"')) {
        $this->connection()->executeStatement($query->getStatement());
      }
    }
  }

  private function storedText(string $commentId): string {
    $text = $this->connection()->fetchOne('SELECT content FROM comment WHERE uuid = ?', [$commentId]);
    self::assertIsString($text);

    return $text;
  }

  private function connection(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager->getConnection();
  }
}
