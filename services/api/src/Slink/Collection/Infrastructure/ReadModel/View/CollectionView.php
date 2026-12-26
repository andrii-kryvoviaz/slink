<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\ReadModel\View;

use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Slink\Collection\Infrastructure\ReadModel\Repository\CollectionRepository;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\Contract\OwnerAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\VersionedView;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Table(name: '`collection`')]
#[ORM\Entity(repositoryClass: CollectionRepository::class)]
class CollectionView extends AbstractView implements OwnerAwareInterface, CursorAwareInterface, HasResource {
  use VersionedView;

  #[ORM\OneToMany(targetEntity: CollectionItemView::class, mappedBy: 'collection', cascade: ['remove'], orphanRemoval: true)]
  private Collection $items;

  public function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    #[Groups(['public', 'reference'])]
    #[SerializedName('id')]
    private string $uuid,

    #[ORM\OneToOne(targetEntity: ResourceView::class, fetch: 'EAGER')]
    #[ORM\JoinColumn(name: 'uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private ResourceView $resource,

    #[ORM\Column(type: 'string', length: 105)]
    #[Groups(['public', 'reference'])]
    private string $name,

    #[ORM\Column(type: 'string', length: 500)]
    #[Groups(['public'])]
    private string $description,

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['public'])]
    private ?DateTime $updatedAt = null,
  ) {
    $this->items = new ArrayCollection();
  }

  public function getId(): string {
    return $this->uuid;
  }

  public function getUuid(): string {
    return $this->uuid;
  }

  public function getResource(): ResourceView {
    return $this->resource;
  }

  public function resource(): Resource {
    return $this->resource->toResource();
  }

  public function getUser(): UserView {
    $user = $this->resource->getUser();

    if ($user === null) {
      throw new \LogicException('A collection has no owner.');
    }

    return $user;
  }

  #[Groups(['public'])]
  #[SerializedName('userId')]
  public function getUserId(): string {
    return $this->getUser()->getUuid();
  }

  public function isOwnedBy(?ID $userId): bool {
    return $this->resource->isOwnedBy($userId);
  }

  public function getItems(): Collection {
    return $this->items;
  }

  public function getName(): string {
    return $this->name;
  }

  public function getDescription(): string {
    return $this->description;
  }

  #[Groups(['public'])]
  public function getCreatedAt(): DateTime {
    return $this->resource->getCreatedAt();
  }

  public function getUpdatedAt(): ?DateTime {
    return $this->updatedAt;
  }

  public function updateDetails(string $name, string $description, DateTime $updatedAt): void {
    $this->name = $name;
    $this->description = $description;
    $this->updatedAt = $updatedAt;
  }

  public function touch(): void {
    $this->updatedAt = DateTime::now();
  }

  public function getCursorId(): string {
    return $this->uuid;
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->resource->getCreatedAt();
  }
}
