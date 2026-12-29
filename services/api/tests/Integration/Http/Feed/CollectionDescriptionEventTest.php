<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Application\Service\Explore;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;

#[Group('feed-delivery')]
#[Group('sc-1222')]
final class CollectionDescriptionEventTest extends HttpTestCase {
  use DrivesFeedDelivery;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();
    $this->recordFeedPublications();

    $this->createUser('collection-event-owner@local.test', 'collectioneventowner', self::PASSWORD);
    $this->token = $this->login('collectioneventowner', self::PASSWORD);
  }

  #[Test]
  public function editingTheDescriptionOfACollectionInExploreAnnouncesAResourceUpdate(): void {
    $collectionId = $this->createCollection($this->token);
    $explore = static::getContainer()->get(Explore::class);
    self::assertInstanceOf(Explore::class, $explore);
    $explore->add(ID::fromString($collectionId));
    $this->entityManager()->flush();
    $this->consumeAll();

    $this->entityManager()->clear();
    self::assertSame(200, $this->sendJson('PATCH', \sprintf('/api/collections/%s', $collectionId), $this->token, [
            'name' => 'functional-collection',
      'description' => 'changed description',
    ]));
    $this->consumeAll();

    $message = array_last($this->publisher->messages);
    self::assertNotNull($message);
    self::assertSame('resource_updated', $message['data']['event']);
    self::assertSame($collectionId, $message['data']['resource']['id']);
    self::assertSame('changed description', $message['data']['resource']['description']);
  }

  private function consumeAll(): void {
    while ($this->pending() > 0) {
      $this->consumeOne();
    }
  }
}
