<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\HttpTestCase;

#[Group('feed-delivery')]
#[Group('sc-1711')]
#[Group('sc-1716')]
#[Group('sc-1222')]
#[Group('sc-1713')]
final class ImageFeedVisibilityTest extends HttpTestCase {
  use DrivesExplore;
  use DrivesFeedDelivery;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();
    $this->createUser('feed-owner@local.test', 'feedowner', self::PASSWORD);
    $this->token = $this->login('feedowner', self::PASSWORD);
  }

  #[Test]
  #[TestWith([true, false, 1])]
  #[TestWith([false, false, 0])]
  #[TestWith([false, true, 1])]
  public function aNewImageIsAnnouncedOnceOnlyWhenItGetsAnExploreItem(bool $isPublic, bool $automatic, int $queued): void {
    $this->recordFeedPublications();
    $this->allowOnlyPublicImages($automatic);

    $imageId = $this->uploadImage($this->token, $isPublic);

    self::assertCount($queued, $this->explored());
    self::assertSame($queued, $this->pending());

    if ($queued === 1) {
      $this->consumeOne();
      $this->assertPublished('resource_added', $imageId);
    }
  }

  #[Test]
  public function makingAnImagePublicAnnouncesItAndMakingItPrivateRemovesIt(): void {
    $this->recordFeedPublications();
    $imageId = $this->uploadImage($this->token, false);
    self::assertSame(0, $this->pending());

    $this->addToExplore($this->token, $imageId);
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('resource_added', $imageId);

    $this->removeFromExplore($this->token, $imageId);
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('resource_removed', $imageId);
  }

  #[Test]
  public function deletingAnImageAnotherWriterPublishedRemovesItFromTheFeed(): void {
    $this->recordFeedPublications();
    $imageId = $this->uploadImage($this->token, false);

    $this->deleteAfterAnotherWriterSets($imageId, true);

    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('resource_removed', $imageId);
  }

  #[Test]
  public function deletingAnImageAnotherWriterHidQueuesNothing(): void {
    $imageId = $this->uploadImage($this->token, true);
    $this->connection()->executeStatement('DELETE FROM message_queue');

    $this->deleteAfterAnotherWriterSets($imageId, false);

    self::assertSame(0, $this->pending());
  }

  #[Test]
  public function deletingAPublishedImageRemovesItsItemAndAnnouncesItOnce(): void {
    $this->recordFeedPublications();
    $imageId = $this->uploadImage($this->token, true);
    self::assertSame([$imageId], $this->explored());
    $this->consumeOne();

    $this->entityManager()->clear();
    self::assertContains($this->sendJson('DELETE', '/api/image/' . $imageId, $this->token), [200, 204]);

    self::assertSame([], $this->explored());
    self::assertSame(1, $this->pending());
    $this->consumeOne();
    $this->assertPublished('resource_removed', $imageId);
    self::assertSame(0, $this->pending());
  }

  #[Test]
  public function hidingAnImageThatIsAlreadyHiddenAnnouncesNothing(): void {
    $imageId = $this->uploadImage($this->token, true);
    $this->deleteExploreItem($imageId);
    $this->connection()->executeStatement('DELETE FROM message_queue');

    self::assertSame(200, $this->sendJson('DELETE', '/api/feeds/explore/items', $this->token, ['resourceIds' => [$imageId]]));

    self::assertSame(0, $this->pending());
  }

  private function deleteAfterAnotherWriterSets(string $imageId, bool $isPublic): void {
    $entityManager = $this->entityManager();
    $entityManager->clear();
    $image = $entityManager->find(ImageView::class, $imageId);
    self::assertNotNull($image);
    self::assertSame(!$isPublic, $image->getAttributes()->isPublic());

    if ($isPublic) {
      $this->insertExploreItem($imageId, $this->connection());
    } else {
      $this->deleteExploreItem($imageId, $this->connection());
    }

    $entityManager->remove($image);
    $entityManager->flush();
  }
}
