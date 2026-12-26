<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Domain\ValueObject\CommentTopic;
use Slink\Feed\Domain\ValueObject\FeedTopic;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Service\MercureServerSentEventPublisher;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;

#[Group('sc-888')]
final class MercureServerSentEventPublisherTest extends TestCase {
  /** @var list<Update> */
  private array $updates = [];

  private MercureServerSentEventPublisher $publisher;

  protected function setUp(): void {
    $this->updates = [];

    $hub = new MockHub(
      'https://mercure.slink.example/.well-known/mercure',
      new StaticTokenProvider('token'),
      function (Update $update): string {
        $this->updates[] = $update;

        return 'update-id';
      },
    );

    $this->publisher = new MercureServerSentEventPublisher($hub);
  }

  #[Test]
  public function itPublishesPrivateUpdateWithTopicAndJsonData(): void {
    $data = ['event' => 'comment_created', 'comment' => ['id' => 'c1']];

    $this->publisher->publish(CommentTopic::fromResourceId(ID::fromString('0b6e4f0a-1a6f-4f3c-9d5e-2f4f1c9c1e11')), $data, true);

    $this->assertCount(1, $this->updates);
    $update = $this->updates[0];

    $this->assertSame(['comments/resource/0b6e4f0a-1a6f-4f3c-9d5e-2f4f1c9c1e11'], $update->getTopics());
    $this->assertSame($data, json_decode($update->getData(), true, 512, JSON_THROW_ON_ERROR));
    $this->assertTrue($update->isPrivate());
  }

  #[Test]
  public function itPublishesPublicUpdateByDefault(): void {
    $this->publisher->publish(FeedTopic::explore(), ['event' => 'image_uploaded']);

    $this->assertCount(1, $this->updates);
    $this->assertFalse($this->updates[0]->isPrivate());
  }
}
