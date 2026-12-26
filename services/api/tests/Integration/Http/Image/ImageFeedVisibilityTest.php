<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\VisibilitySeams;

#[Group('feed-delivery')]
#[Group('sc-1711')]
final class ImageFeedVisibilityTest extends HttpTestCase {
  use DrivesFeedDelivery;
  use VisibilitySeams;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();
    $this->createUser('feed-owner@local.test', 'feedowner', self::PASSWORD);
    $this->token = $this->login('feedowner', self::PASSWORD);
  }

  #[Test]
  #[TestWith([true, 1])]
  #[TestWith([false, 0])]
  public function aNewImageIsAnnouncedOnlyWhenThePortCallsItPublic(bool $isPublic, int $queued): void {
    $implementation = static::getContainer()->get(self::visibility());
    $this->useEnv([]);
    static::getContainer()->set($implementation::class, $this->visibilityAnswering($isPublic));

    $this->uploadImage($this->token, !$isPublic);

    self::assertSame($queued, $this->pending());
  }

  #[Test]
  public function makingAnImagePublicAnnouncesItAndMakingItPrivateRemovesIt(): void {
    $this->recordFeedPublications();
    $imageId = $this->uploadImage($this->token, false);
    self::assertSame(0, $this->pending());

    $this->publish($imageId, true);
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('image_added', $imageId);

    $this->publish($imageId, false);
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('image_removed', $imageId);
  }

  #[Test]
  public function deletingAnImageAnotherWriterPublishedRemovesItFromTheFeed(): void {
    $this->recordFeedPublications();
    $imageId = $this->uploadImage($this->token, false);

    $this->deleteAfterAnotherWriterSets($imageId, true);

    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('image_removed', $imageId);
  }

  #[Test]
  public function deletingAnImageAnotherWriterHidQueuesNothing(): void {
    $imageId = $this->uploadImage($this->token, true);
    $this->connection()->executeStatement('DELETE FROM message_queue');

    $this->deleteAfterAnotherWriterSets($imageId, false);

    self::assertSame(0, $this->pending());
  }

  private function publish(string $imageId, bool $isPublic): void {
    self::assertContains(
      $this->sendJson('PATCH', '/api/image/' . $imageId, $this->token, ['isPublic' => $isPublic]),
      [200, 204],
    );
  }

  private function deleteAfterAnotherWriterSets(string $imageId, bool $isPublic): void {
    $entityManager = $this->entityManager();
    $entityManager->clear();
    $image = $entityManager->find(ImageView::class, $imageId);
    self::assertNotNull($image);
    $this->connection()->executeStatement(
      'UPDATE image SET is_public = ? WHERE uuid = ?',
      [(int) $isPublic, $imageId],
    );
    self::assertSame(!$isPublic, $image->getAttributes()->isPublic());

    $entityManager->remove($image);
    $entityManager->flush();
  }
}
