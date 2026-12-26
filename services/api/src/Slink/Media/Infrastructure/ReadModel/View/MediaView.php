<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ReadModel\View;

use DateTimeInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\ReadModel\Repository\MediaRepository;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\Contract\OwnerAwareInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\Cursor;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\VersionedView;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Table(name: '`media`')]
#[ORM\Entity(repositoryClass: MediaRepository::class)]
#[ORM\HasLifecycleCallbacks]
class MediaView extends AbstractView implements CursorAwareInterface, OwnerAwareInterface, HasResource {
  use VersionedView;

  #[ORM\Column(type: 'string', length: 32, nullable: true)]
  private ?string $license = null;

  private ?bool $listed = null;

  /**
   * @param string $uuid
   * @param ResourceView $resource
   * @param MediaAttributes $attributes
   * @param MediaMetadata|null $metadata
   */
  public function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    #[Groups(['public'])]
    #[SerializedName('id')]
    private string          $uuid,

    #[ORM\OneToOne(targetEntity: ResourceView::class, fetch: 'EAGER')]
    #[ORM\JoinColumn(name: 'uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private ResourceView    $resource,

    #[ORM\Embedded(class: MediaAttributes::class, columnPrefix: false)]
    #[Groups(['public'])]
    private MediaAttributes $attributes,

    #[ORM\Embedded(class: MediaMetadata::class, columnPrefix: false)]
    #[Groups(['public'])]
    private ?MediaMetadata  $metadata = null,
  ) {
  }

  #[ORM\PostLoad]
  public function hydrateAttributes(): void {
    $this->attributes = $this->attributes->withResource($this->resource->getCreatedAt(), $this->resource->getViews(), false);
  }

  public function isResolved(): bool {
    return $this->listed !== null;
  }

  public function resolve(bool $listed): void {
    $this->listed = $listed;
  }

  /**
   * @return MediaAttributes
   */
  public function getAttributes(): MediaAttributes {
    return $this->attributes->withResource(
      $this->resource->getCreatedAt(),
      $this->resource->getViews(),
      $this->listed ?? $this->attributes->isPublic(),
    );
  }

  public function getResource(): ResourceView {
    return $this->resource;
  }

  public function resource(): Resource {
    return $this->resource->toResource();
  }

  /**
   * @return string
   */
  public function getCursorId(): string {
    return $this->uuid;
  }

  /**
   * @return DateTimeInterface
   */
  public function getCursorTimestamp(): DateTimeInterface {
    return $this->resource->getCreatedAt();
  }

  #[Groups(['feed'])]
  public function getPosition(): string {
    return Cursor::fromEntity($this)->position();
  }

  /**
   * @return string|null
   */
  public function getDescription(): ?string {
    return $this->attributes->getDescription();
  }

  /**
   * @return string
   */
  public function getFileName(): string {
    return $this->attributes->getFileName();
  }

  public function key(): Key {
    return $this->attributes->key();
  }

  /**
   * @return MediaMetadata|null
   */
  public function getMetadata(): ?MediaMetadata {
    return $this->metadata;
  }

  /**
   * @return string
   */
  public function getMimeType(): string {
    return $this->metadata?->getMimeType() ?? 'unknown';
  }

  /**
   * @return ?UserView
   */
  public function getUser(): ?UserView {
    return $this->resource->getUser();
  }

  public function getUserId(): ?ID {
    $user = $this->getUser();

    if ($user === null) {
      return null;
    }

    return ID::fromString($user->getUuid());
  }

  public function isOwnedBy(?ID $userId): bool {
    return $this->resource->isOwnedBy($userId);
  }

  /**
   * @return string
   */
  public function getUuid(): string {
    return $this->uuid;
  }

  #[Groups(['public'])]
  #[SerializedName('owner')]
  public function getOwner(): UserView|GuestUser {
    return $this->getUser() ?? GuestUser::create();
  }

  /**
   * @param MediaAttributes $attributes
   * @return void
   */
  public function updateAttributes(MediaAttributes $attributes): void {
    $this->attributes = $attributes;
  }

  public function touch(): void {
    $this->attributes = clone $this->attributes->withUpdatedAt(DateTime::now());
  }

  /**
   * @param MediaMetadata $metadata
   * @return void
   */
  public function updateMetadata(MediaMetadata $metadata): void {
    $this->metadata = $metadata;
  }

  #[Groups(['private'])]
  #[SerializedName('tags')]
  public function getTags(): Collection {
    return $this->resource->getTags();
  }

  public function getLicense(): ?License {
    return License::tryFrom($this->license ?? '');
  }

  public function setLicense(?License $license): void {
    $this->license = $license?->value;
  }

  /**
   * @return array<string, mixed>
   */
  public function toPayload(): array {
    $attributes = $this->getAttributes()->toPayload();
    unset($attributes['description']);

    return [
      'id' => $this->uuid,
      'user' => $this->getOwner(),
      'license' => $this->license,
      ...$attributes,
      'caption' => $this->getDescription(),
      ...$this->metadata ? $this->metadata->toPayload() : []
    ];
  }
}
