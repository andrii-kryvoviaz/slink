<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ReadModel\View;

use DateTimeInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Slink\Media\Domain\Enum\License;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\ReadModel\Repository\MediaRepository;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\VersionedView;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Infrastructure\ReadModel\View\UserView;

#[ORM\Table(name: '`media`')]
#[ORM\Entity(repositoryClass: MediaRepository::class)]
class MediaView extends AbstractView implements CursorAwareInterface, HasResource {
  use VersionedView;

  #[ORM\Column(type: 'string', length: 32, nullable: true)]
  private ?string $license = null;

  private bool $preserved = false;

  /**
   * @param string $uuid
   * @param ResourceView $resource
   * @param MediaAttributes $attributes
   * @param MediaMetadata|null $metadata
   */
  public function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private string          $uuid,

    #[ORM\OneToOne(targetEntity: ResourceView::class, fetch: 'EAGER')]
    #[ORM\JoinColumn(name: 'uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private ResourceView    $resource,

    #[ORM\Embedded(class: MediaAttributes::class, columnPrefix: false)]
    private MediaAttributes $attributes,

    #[ORM\Embedded(class: MediaMetadata::class, columnPrefix: false)]
    private ?MediaMetadata  $metadata = null,
  ) {
  }

  /**
   * @return MediaAttributes
   */
  public function getAttributes(): MediaAttributes {
    return $this->attributes;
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

  public function type(): ResourceType {
    return $this->resource->getType();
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
  public function previewFileName(): string {
    return $this->metadata?->getKind()->preview($this->getFileName()) ?? $this->getFileName();
  }

  /**
   * @return list<Key>
   */
  public function files(): array {
    $files = $this->metadata?->getKind()->files($this->getFileName()) ?? [$this->getFileName()];

    return \array_map(Key::parse(...), $files);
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

  public function preserve(): void {
    $this->preserved = true;
  }

  public function isPreserved(): bool {
    return $this->preserved;
  }

  public function getTags(): Collection {
    return $this->resource->getTags();
  }

  public function getLicense(): ?License {
    return License::tryFrom($this->license ?? '');
  }

  public function setLicense(?License $license): void {
    $this->license = $license?->value;
  }
}
