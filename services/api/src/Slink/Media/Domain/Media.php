<?php

declare(strict_types=1);

namespace Slink\Media\Domain;

use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Event\MediaAttributesWasUpdated;
use Slink\Media\Domain\Event\MediaLicenseWasUpdated;
use Slink\Media\Domain\Event\MediaMetadataWasUpdated;
use Slink\Media\Domain\Event\MediaPosterWasUpdated;
use Slink\Media\Domain\Event\MediaTagsWereReassigned;
use Slink\Media\Domain\Event\MediaWasCreated;
use Slink\Media\Domain\Event\MediaWasDeleted;
use Slink\Media\Domain\Event\MediaWasTagged;
use Slink\Media\Domain\Event\MediaWasUntagged;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Domain\ValueObject\TagSet;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Domain\Taggable;
use Slink\Shared\Domain\AbstractAggregateRoot;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class Media extends AbstractAggregateRoot implements Commentable, Bookmarkable, Taggable, Shareable {
  private MediaAttributes $attributes;

  private MediaMetadata $metadata;

  private ?License $license = null;

  private TagSet $tags;

  private function __construct(ID $id, private readonly Resource $resource) {
    parent::__construct($id);

    $this->tags = TagSet::create();
  }

  public static function create(
    ID $id,
    ?ID $userId,
    MediaAttributes $attributes,
    MediaMetadata $metadata,
    ?License $license = null,
  ): self {
    $type = $metadata->getKind()->type();
    $createdAt = DateTime::now();
    $media = new self($id, Resource::create($id, $type, $userId, $createdAt));

    $media->recordThat(new MediaWasCreated($id, $userId, $attributes, $type, $createdAt, $metadata, $license));

    return $media;
  }

  /**
   * @param list<ID> $tagIds
   */
  public static function fromView(MediaView $view, array $tagIds): self {
    $media = new self(ID::fromString($view->getUuid()), $view->resource());
    $media->setAttributes($view->getAttributes());
    $media->setMetadata($view->getMetadata() ?? throw new \LogicException('Media view has no metadata.'));
    $media->setLicense($view->getLicense());
    $media->tags = TagSet::create($tagIds);

    return $media;
  }

  public function previewFile(): string {
    return $this->metadata->getKind()->preview($this->attributes->getFileName());
  }

  public function resource(): Resource {
    return $this->resource;
  }

  public function getUserId(): ?ID {
    return $this->resource->ownerId();
  }

  public function isOwnedBy(?ID $userId): bool {
    return $this->resource->isOwnedBy($userId);
  }

  public function getAttributes(): MediaAttributes {
    return $this->attributes;
  }

  private function setAttributes(MediaAttributes $attributes): void {
    $this->attributes = $attributes;
  }

  public function getMetadata(): MediaMetadata {
    return $this->metadata;
  }

  private function setMetadata(MediaMetadata $metadata): void {
    $this->metadata = $metadata;
  }

  public function getLicense(): ?License {
    return $this->license;
  }

  private function setLicense(?License $license): void {
    $this->license = $license;
  }

  public function hasTag(ID $tagId): bool {
    return $this->tags->contains($tagId);
  }

  public function getTags(): TagSet {
    return $this->tags;
  }

  /**
   * @return array<string>
   */
  public function getTagIds(): array {
    return $this->tags->toArray();
  }

  public function updateAttributes(MediaAttributes $attributes): void {
    $this->recordThat(new MediaAttributesWasUpdated($this->aggregateRootId(), $attributes));
  }

  public function updateLicense(?License $license): void {
    $this->recordThat(new MediaLicenseWasUpdated($this->aggregateRootId(), $license));
  }

  public function updateMetadata(MediaMetadata $metadata): void {
    $current = $this->metadata->getKind()->type();
    $next = $metadata->getKind()->type();

    if ($current !== $next) {
      throw new \LogicException(\sprintf('Media of type "%s" cannot become "%s".', $current->value, $next->value));
    }

    $this->recordThat(new MediaMetadataWasUpdated($this->aggregateRootId(), $metadata));
  }

  public function updatePoster(Poster $poster): void {
    $kind = $this->metadata->getKind();

    if (!$kind instanceof Video || $kind->hasPoster()) {
      throw new \LogicException('Only a video without a ready poster can change its poster.');
    }

    $this->recordThat(new MediaPosterWasUpdated($this->aggregateRootId(), $poster));
  }

  public function delete(bool $preserveOnDisk = false): void {
    $this->recordThat(new MediaWasDeleted($this->aggregateRootId(), $preserveOnDisk));
  }

  public function tagWith(ID $tagId, ID $userId): void {
    if ($this->hasTag($tagId)) {
      return;
    }

    $this->recordThat(new MediaWasTagged($this->aggregateRootId(), $tagId, $userId));
  }

  /**
   * @param list<ID> $removed
   * @param list<ID> $added
   */
  public function changeTags(array $removed, array $added): void {
    $tags = TagSet::create($this->tags->getTags());

    foreach ($removed as $tagId) {
      $tags->removeTag($tagId);
    }

    foreach ($added as $tagId) {
      $tags->addTag($tagId);
    }

    if ($this->tags->equals($tags)) {
      return;
    }

    $this->recordThat(new MediaTagsWereReassigned($this->aggregateRootId(), $tags));
  }

  public function removeTag(ID $tagId, ID $userId): void {
    if (!$this->hasTag($tagId)) {
      return;
    }

    $this->recordThat(new MediaWasUntagged($this->aggregateRootId(), $tagId, $userId));
  }

  public function applyMediaWasCreated(MediaWasCreated $event): void {
    $this->setAttributes($event->attributes);

    if ($event->metadata) {
      $this->setMetadata($event->metadata);
    }

    $this->setLicense($event->license);
  }

  public function applyMediaAttributesWasUpdated(MediaAttributesWasUpdated $event): void {
    $this->setAttributes($event->attributes);
  }

  public function applyMediaLicenseWasUpdated(MediaLicenseWasUpdated $event): void {
    $this->setLicense($event->license);
  }

  public function applyMediaMetadataWasUpdated(MediaMetadataWasUpdated $event): void {
    $this->setMetadata($event->metadata);
  }

  public function applyMediaPosterWasUpdated(MediaPosterWasUpdated $event): void {
    $this->setMetadata($this->metadata->withPoster($event->poster));
  }

  public function applyMediaWasDeleted(MediaWasDeleted $event): void {
  }

  public function applyMediaWasTagged(MediaWasTagged $event): void {
    $this->tags->addTag($event->tagId);
  }

  public function applyMediaWasUntagged(MediaWasUntagged $event): void {
    $this->tags->removeTag($event->tagId);
  }

  public function applyMediaTagsWereReassigned(MediaTagsWereReassigned $event): void {
    $this->tags = $event->tags;
  }
}
