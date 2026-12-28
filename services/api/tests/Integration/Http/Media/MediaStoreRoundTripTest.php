<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use EventSauce\EventSourcing\Header;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Event\MediaMetadataWasUpdated;
use Slink\Media\Domain\Event\MediaWasCreated;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\Event\EventDispatcher;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Tests\Integration\Http\Double\RecordingMessageDispatcher;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\Image\DrivesImageWrites;
use Tests\Integration\Http\Store\ViewBackedStoreRoundTripTestCase;

/**
 * @extends ViewBackedStoreRoundTripTestCase<Media>
 */
#[Group('sc-1179')]
#[Group('sc-1215')]
#[Group('sc-1220')]
#[Group('sc-1225')]
final class MediaStoreRoundTripTest extends ViewBackedStoreRoundTripTestCase {
  use DrivesExplore;
  use DrivesImageWrites;

  private const string DESCRIPTION = 'Tom & Jerry <b>"quoted"</b>';
  private const string STORED_DESCRIPTION = 'Tom & Jerry <b>"quoted"</b>';
  private const string UNKNOWN_IMAGE_ID = '11111111-2222-4333-8444-555555555555';
  private const string TIMESTAMP_FORMAT = 'Y-m-d H:i:s';

  #[\Override]
  protected function createAggregate(): ID {
    $this->bootActors();

    return ID::fromString($this->uploadTaggedLicensedImage(self::DESCRIPTION));
  }

  #[\Override]
  protected function fetch(ID $id): Media {
    $media = $this->mediaStore()->get($id);
    self::assertInstanceOf(Media::class, $media);

    return $media;
  }

  #[\Override]
  protected function aggregateState(object $aggregate): array {
    $attributes = $aggregate->getAttributes();
    $metadata = $aggregate->getMetadata();
    $tagIds = $aggregate->getTagIds();
    \sort($tagIds);

    return [
      'ownerId' => $aggregate->getUserId()?->toString(),
      'fileName' => $attributes->getFileName(),
      'description' => $attributes->getDescription(),
      'alt' => $attributes->getAlt(),
      'isPublic' => $this->isListed($aggregate->aggregateRootId()->toString()),
      'createdAt' => $aggregate->resource()->createdAt()->format(self::TIMESTAMP_FORMAT),
      'updatedAt' => $attributes->getUpdatedAt()?->format(self::TIMESTAMP_FORMAT),
      'views' => $aggregate->resource()->views(),
      'size' => $metadata->getSize(),
      'mimeType' => $metadata->getMimeType(),
      'kind' => ['type' => $metadata->getKind()->type()->value, ...$metadata->getKind()->facts()],
      'sha1Hash' => $metadata->getSha1Hash(),
      'tagIds' => $tagIds,
      'license' => $aggregate->getLicense()?->value,
    ];
  }

  #[\Override]
  protected function storedState(ID $id): array {
    $row = $this->readModel()->fetchAssociative(
      'SELECT m.*, r.user_id, r.views, r.created_at FROM media m JOIN resource r ON r.uuid = m.uuid WHERE m.uuid = ?',
      [$id->toString()],
    );
    self::assertIsArray($row);

    return [
      'ownerId' => $row['user_id'],
      'fileName' => $row['file_name'],
      'description' => $row['description'],
      'alt' => $row['alt'],
      'isPublic' => \in_array($id->toString(), $this->explored(), true),
      'createdAt' => $this->secondsOf($row['created_at']),
      'updatedAt' => $this->secondsOf($row['updated_at']),
      'views' => (int) $row['views'],
      'size' => (int) $row['size'],
      'mimeType' => $row['mime_type'],
      'kind' => \json_decode((string) $row['kind'], true),
      'sha1Hash' => $row['sha1_hash'],
      'tagIds' => $this->readModel()->fetchFirstColumn(
        'SELECT tag_id FROM resource_tag WHERE resource_id = ? ORDER BY tag_id',
        [$id->toString()],
      ),
      'license' => $row['license'],
    ];
  }

  #[\Override]
  protected function rootTable(): string {
    return 'media';
  }

  #[Test]
  public function reloadedImageHoldsItsOwnerAttributesMetadataTagsAndLicense(): void {
    $id = $this->createAggregate();

    $image = $this->reload($id);

    self::assertSame($this->ownerId, $image->getUserId()?->toString());
    self::assertSame(self::STORED_DESCRIPTION, $image->getAttributes()->getDescription());
    self::assertTrue($this->isListed($id->toString()));
    self::assertSame(0, $image->resource()->views());
    self::assertSame('image/png', $image->getMetadata()->getMimeType());
    self::assertEquals(new Image(2, 2), $image->getMetadata()->getKind());
    self::assertSame([$this->attachedTagId], $image->getTagIds());
    self::assertSame(License::CC_BY, $image->getLicense());
  }

  #[Test]
  public function everyWriteOnAnImageSucceeds(): void {
    $this->bootActors();

    $imageId = $this->uploadTaggedLicensedImage(self::DESCRIPTION);
    self::assertWriteSucceeded($this->performWrite('addToCollection', $imageId));
    self::assertWriteSucceeded($this->performWrite('untag', $imageId));
    self::assertSame(200, $this->viewImage($imageId));
    self::assertWriteSucceeded($this->deleteImage($imageId));

    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $imageId));
  }

  #[Test]
  public function storingDispatchesDecoratedMessages(): void {
    $existing = $this->reload($this->createAggregate());
    $dispatcher = new RecordingMessageDispatcher();
    $container = $this->independentContainer();
    $container->set(EventDispatcher::class, $dispatcher);
    $imageId = ID::generate();

    $this->mediaStoreOf($container)->store(Media::create(
      $imageId,
      ID::generate(),
      $existing->getAttributes(),
      $existing->getMetadata(),
    ));

    $this->assertDecoratedMessage($dispatcher, MediaWasCreated::class, $imageId, 'slink.media.domain.event.media_was_created');
  }

  #[Test]
  public function updatingTheMetadataDispatchesTheMediaEvent(): void {
    $id = $this->createAggregate();
    $dispatcher = new RecordingMessageDispatcher();
    $container = $this->independentContainer();
    $container->set(EventDispatcher::class, $dispatcher);
    $store = $this->mediaStoreOf($container);
    $media = $store->get($id);
    self::assertInstanceOf(Media::class, $media);

    $media->updateMetadata($media->getMetadata());
    $store->store($media);

    $this->assertDecoratedMessage($dispatcher, MediaMetadataWasUpdated::class, $id, 'slink.media.domain.event.media_metadata_was_updated');
  }

  #[Test]
  public function viewingAnImageCountsTheViewAndLeavesItsDescriptionUnchanged(): void {
    $id = $this->createAggregate();
    $description = $this->detailDescription($id->toString());

    self::assertSame([200, 200], [$this->viewImage($id->toString()), $this->viewImage($id->toString())]);

    self::assertSame(2, (int) $this->resourceColumn($id->toString(), 'views'));
    self::assertSame(2, $this->reload($id)->resource()->views());
    self::assertSame(self::STORED_DESCRIPTION, $this->imageColumn($id->toString(), 'description'));
    self::assertSame($description, $this->detailDescription($id->toString()));
  }

  #[Test]
  public function updatingAReloadedImageKeepsItsDescriptionAsTyped(): void {
    $id = $this->createAggregate();
    $description = $this->detailDescription($id->toString());

    self::assertWriteSucceeded($this->updateImage($id->toString(), ['description' => null]));

    self::assertSame(self::STORED_DESCRIPTION, $this->imageColumn($id->toString(), 'description'));
    self::assertSame($description, $this->detailDescription($id->toString()));
    self::assertSame([$this->attachedTagId], $this->reload($id)->getTagIds());
    self::assertSame(License::CC_BY, $this->reload($id)->getLicense());
  }

  #[Test]
  public function anAdminSetsTheLicenseOfAnotherUsersImage(): void {
    $id = $this->createAggregate();

    self::assertWriteSucceeded($this->send(
      'PATCH',
      \sprintf('/api/admin/media/%s', $id->toString()),
      $this->adminToken,
      ['description' => null, 'license' => 'cc-by-sa'],
    ));

    self::assertSame(License::CC_BY_SA, $this->reload($id)->getLicense());
    self::assertSame(self::STORED_DESCRIPTION, $this->imageColumn($id->toString(), 'description'));
  }

  #[Test]
  public function aChangedDescriptionLeavesAnUnknownStoredLicenseInPlace(): void {
    $id = $this->createAggregate();
    $this->readModel()->executeStatement("UPDATE media SET license = 'retired-license' WHERE uuid = ?", [$id->toString()]);

    self::assertWriteSucceeded($this->updateImage($id->toString(), ['description' => 'changed']));

    self::assertSame('changed', $this->imageColumn($id->toString(), 'description'));
    self::assertSame('retired-license', $this->imageColumn($id->toString(), 'license'));
  }

  #[Test]
  public function anImageWithoutAStoredLicenseReloadsWithoutALicense(): void {
    $id = $this->createAggregate();
    $this->readModel()->executeStatement('UPDATE media SET license = NULL WHERE uuid = ?', [$id->toString()]);

    self::assertNull($this->reload($id)->getLicense());
  }

  #[Test]
  public function aGuestUploadReloadsWithNoOwner(): void {
    $this->setAccessSettings(['allowGuestUploads' => true]);
    $this->client->request('POST', '/api/media', ['description' => self::DESCRIPTION], ['image' => $this->sampleImage()]);
    self::assertContains($this->client->getResponse()->getStatusCode(), [200, 201]);
    $id = ID::fromString((string) $this->readModel()->fetchOne("SELECT uuid FROM resource WHERE type = 'image' AND user_id IS NULL"));

    $image = $this->reload($id);

    self::assertNull($image->getUserId());
    self::assertSame($this->storedState($id), $this->aggregateState($image));
  }

  #[Test]
  public function fetchingAnUnknownImageThrowsNotFound(): void {
    $this->expectException(NotFoundException::class);

    $this->mediaStore()->get(ID::fromString(self::UNKNOWN_IMAGE_ID));
  }

  #[Test]
  #[Group('sc-1216')]
  public function aCollectionIsNotFoundAsMediaAndAnUnknownKindIsNamed(): void {
    $id = $this->createAggregate();
    $collectionId = ID::fromString($this->collectionId);
    self::assertCausedBy(NotFoundException::class, $this->failureOf(function () use ($collectionId): void {
      $this->reload($collectionId);
    }));
    $this->readModel()->executeStatement('UPDATE media SET kind = ? WHERE uuid = ?', ['{"type":"hologram"}', $id->toString()]);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The media kind {"type":"hologram"} has no known type.');

    $this->reload($id);
  }

  #[Test]
  #[DataProvider('singleImageWrites')]
  public function writingAnUnknownImageAnswersNotFound(string $write): void {
    $this->bootActors();

    self::assertSame(404, $this->performWrite($write, self::UNKNOWN_IMAGE_ID));
  }

  #[Test]
  #[DataProvider('singleImageWrites')]
  public function writingADeletedImageAnswersNotFound(string $write): void {
    $this->bootActors();
    $imageId = $this->uploadDescribedImage('short-lived');
    self::assertWriteSucceeded($this->tagImage($imageId, $this->attachedTagId));
    self::assertWriteSucceeded($this->deleteImage($imageId));

    self::assertSame(404, $this->performWrite($write, $imageId));
  }

  #[Test]
  public function addingAnUnknownOrDeletedImageToACollectionFailsForThatImage(): void {
    $this->bootActors();
    $deletedId = $this->uploadDescribedImage('short-lived');
    self::assertWriteSucceeded($this->deleteImage($deletedId));

    foreach ([self::UNKNOWN_IMAGE_ID, $deletedId] as $imageId) {
      self::assertSame(201, $this->performWrite('addToCollection', $imageId));
      self::assertSame([$imageId], $this->failedIds());
      self::assertSame(0, $this->countRowsByColumn('item', 'resource_id', $imageId));
    }
  }

  #[Test]
  public function batchDeleteReportsAnUnknownImageAndDeletesTheRest(): void {
    $this->bootActors();
    $imageId = $this->uploadDescribedImage('batched');

    $status = $this->send('DELETE', '/api/media/batch', $this->ownerToken, [
      'mediaIds' => [$imageId, self::UNKNOWN_IMAGE_ID],
    ]);

    self::assertSame(200, $status);
    self::assertSame([self::UNKNOWN_IMAGE_ID], $this->failedIds());
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $imageId));
  }

  #[Test]
  public function batchDeleteDeletesAnImageListedTwiceOnce(): void {
    $this->bootActors();
    $imageId = $this->uploadDescribedImage('listed twice');

    $status = $this->send('DELETE', '/api/media/batch', $this->ownerToken, [
      'mediaIds' => [$imageId, $imageId],
    ]);

    self::assertSame(200, $status);
    self::assertSame([$imageId], $this->deletedIds());
    self::assertSame([], $this->failedIds());
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $imageId));
  }

  #[Test]
  public function batchReassignReportsAnUnknownImageAndReassignsTheRest(): void {
    $this->bootActors();
    $imageId = $this->uploadDescribedImage('batched');

    $status = $this->send('PUT', '/api/media/batch', $this->ownerToken, [
      'assignments' => [
        $imageId => ['tagIds' => [$this->freeTagId]],
        self::UNKNOWN_IMAGE_ID => ['tagIds' => [$this->freeTagId]],
      ],
    ]);

    self::assertSame(200, $status);
    self::assertSame([self::UNKNOWN_IMAGE_ID], $this->failedIds());
    self::assertSame([$this->freeTagId], $this->reload(ID::fromString($imageId))->getTagIds());
  }

  #[Test]
  public function purgingAUserRemovesTheirImagesThroughTheStore(): void {
    $this->bootActors();
    $firstImageId = $this->uploadTaggedLicensedImage(self::DESCRIPTION);
    $secondImageId = $this->uploadDescribedImage('second');
    self::assertSame(2, $this->countOwnedRows('media', $this->ownerId));

    $this->softDelete($this->adminToken, $this->ownerId);
    self::assertSame(204, $this->send('DELETE', '/api/user/' . $this->ownerId, $this->adminToken));

    self::assertSame(0, $this->countRowsByColumn('resource', 'user_id', $this->ownerId));
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $firstImageId));
    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', $secondImageId));
  }

  #[Test]
  #[Group('sc-1203')]
  public function bothOfTwoConcurrentViewsCount(): void {
    $id = $this->createAggregate();
    $first = $this->independentKernel();
    $second = $this->independentKernel();
    $this->mediaStoreOf($this->containerOf($first))->get($id);
    $this->mediaStoreOf($this->containerOf($second))->get($id);

    $this->viewIn($first, $id);
    $this->viewIn($second, $id);

    self::assertSame(2, (int) $this->resourceColumn($id->toString(), 'views'));
  }

  #[Test]
  public function loadingManyImagesLeavesOutUnknownAndCollectionIds(): void {
    $this->bootActors();
    $first = $this->uploadTaggedLicensedImage('first');
    $second = $this->uploadDescribedImage('second');
    $this->entityManager()->clear();

    $loaded = $this->mediaStore()->getByIds([$first, self::UNKNOWN_IMAGE_ID, $this->collectionId, $second])->toArray();

    self::assertEqualsCanonicalizing([$first, $second], \array_keys($loaded));

    foreach ([$first, $second] as $imageId) {
      $media = $loaded[$imageId];
      self::assertInstanceOf(Media::class, $media);
      self::assertSame($this->storedState(ID::fromString($imageId)), $this->aggregateState($media));
    }

    $this->readModel()->executeStatement('UPDATE media SET kind = ? WHERE uuid = ?', ['{"type":"image","width":2}', $second]);
    $this->entityManager()->clear();

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The media kind {"type":"image","width":2} has no valid height.');

    $this->mediaStore()->getByIds([$first, $second]);
  }

  #[Test]
  public function loadingManyImagesRunsTheSameQueriesForAnyNumberOfThem(): void {
    $this->bootActors();
    $single = [$this->uploadTaggedLicensedImage('single')];
    $several = [
      $this->uploadTaggedLicensedImage('one of several'),
      $this->uploadTaggedLicensedImage('two of several'),
      $this->uploadTaggedLicensedImage('three of several'),
    ];
    self::assertSame(201, $this->uploadImageWithFields($this->adminToken, ['description' => 'of another owner']));
    $several[] = $this->extractId((string) $this->client->getResponse()->getContent());

    $expected = $this->queriesOfLoading($single);

    self::assertGreaterThan(0, $expected);
    self::assertSame($expected, $this->queriesOfLoading($several));
  }

  /**
   * @param list<string> $ids
   */
  private function queriesOfLoading(array $ids): int {
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $this->entityManager()->clear();
    $holder->reset();

    self::assertCount(\count($ids), $this->mediaStore()->getByIds($ids)->toArray());

    return \count($holder->getData()['read_model'] ?? []);
  }

  private function containerOf(KernelInterface $kernel): ContainerInterface {
    /** @var ContainerInterface $container */
    $container = $kernel->getContainer()->get('test.service_container');

    return $container;
  }

  private function viewIn(KernelInterface $kernel, ID $id): void {
    $request = Request::create(
      \sprintf('/api/media/public/%s.png', $id->toString()),
      'GET',
      server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->adminToken],
    );
    $response = $kernel->handle($request);

    \ob_start();
    $response->sendContent();
    \ob_end_clean();

    if ($kernel instanceof TerminableInterface) {
      $kernel->terminate($request, $response);
    }

    self::assertSame(200, $response->getStatusCode());
  }

  private function assertDecoratedMessage(RecordingMessageDispatcher $dispatcher, string $event, ID $id, string $type): void {
    self::assertCount(1, $dispatcher->messages);
    $message = $dispatcher->messages[0];
    self::assertSame($event, $message->payload()::class);
    self::assertSame($id->toString(), $message->aggregateRootId()?->toString());
    self::assertSame($type, $message->header(Header::EVENT_TYPE));
    self::assertSame('slink.media.domain.media', $message->header(Header::AGGREGATE_ROOT_TYPE));
    self::assertNotNull($message->header(Header::AGGREGATE_ROOT_VERSION));
    self::assertNotNull($message->header(Header::TIME_OF_RECORDING));
  }

  /**
   * @return list<string>
   */
  private function deletedIds(): array {
    /** @var array{data?: array{processed?: list<string>}, processed?: list<string>} $payload */
    $payload = $this->responsePayload();

    return $payload['data']['processed'] ?? $payload['processed'] ?? [];
  }

  /**
   * @return list<string>
   */
  private function failedIds(): array {
    /** @var array{data?: array{failed?: list<array{id: string}>}, failed?: list<array{id: string}>} $payload */
    $payload = $this->responsePayload();
    $failed = $payload['data']['failed'] ?? $payload['failed'] ?? [];

    return \array_column($failed, 'id');
  }

  private function mediaStore(): MediaStoreRepositoryInterface {
    return $this->mediaStoreOf(static::getContainer());
  }

  private function mediaStoreOf(ContainerInterface $container): MediaStoreRepositoryInterface {
    /** @var MediaStoreRepositoryInterface $store */
    $store = $container->get(MediaStoreRepositoryInterface::class);

    return $store;
  }
}
