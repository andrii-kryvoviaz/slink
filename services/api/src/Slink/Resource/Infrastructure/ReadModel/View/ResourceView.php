<?php

declare(strict_types=1);

namespace Slink\Resource\Infrastructure\ReadModel\View;

use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Infrastructure\ReadModel\Repository\ResourceRepository;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\Contract\OwnerAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractView;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Infrastructure\ReadModel\View\UserView;

#[ORM\Table(name: '`resource`')]
#[ORM\Entity(repositoryClass: ResourceRepository::class)]
#[ORM\Index(name: 'idx_resource_user_created_at', columns: ['user_id', 'created_at'])]
#[ORM\Index(name: 'idx_resource_type', columns: ['type'])]
class ResourceView extends AbstractView implements CursorAwareInterface, OwnerAwareInterface {
  #[ORM\ManyToMany(targetEntity: TagView::class)]
  #[ORM\JoinTable(name: 'resource_tag')]
  #[ORM\JoinColumn(name: 'resource_id', referencedColumnName: 'uuid', onDelete: 'CASCADE')]
  #[ORM\InverseJoinColumn(name: 'tag_id', referencedColumnName: 'uuid', onDelete: 'CASCADE')]
  private Collection $tags;

  public function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private string        $uuid,

    #[ORM\Column(type: 'string', length: 16, enumType: ResourceType::class)]
    private ResourceType  $type,

    #[ORM\ManyToOne(targetEntity: UserView::class, fetch: 'EAGER')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'uuid', nullable: true)]
    private ?UserView     $user,

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int           $views,

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTime      $createdAt,
  ) {
    $this->tags = new ArrayCollection();
  }

  /**
   * @return Collection<int, TagView>
   */
  public function getTags(): Collection {
    return $this->tags;
  }

  public function addTag(TagView $tag): void {
    if (!$this->tags->contains($tag)) {
      $this->tags->add($tag);
    }
  }

  public function removeTag(TagView $tag): void {
    if ($this->tags->contains($tag)) {
      $this->tags->removeElement($tag);
    }
  }

  public function clearTags(): void {
    $this->tags->clear();
  }

  public function getUuid(): string {
    return $this->uuid;
  }

  public function getType(): ResourceType {
    return $this->type;
  }

  public function getUser(): ?UserView {
    return $this->user;
  }

  public function getViews(): int {
    return $this->views;
  }

  public function getCreatedAt(): DateTime {
    return $this->createdAt;
  }

  public function isOwnedBy(?ID $userId): bool {
    return $this->toResource()->isOwnedBy($userId);
  }

  public function toResource(): Resource {
    return Resource::fromStored(
      ID::fromString($this->uuid),
      $this->type,
      $this->ownerId(),
      $this->views,
      $this->createdAt,
    );
  }

  private function ownerId(): ?ID {
    if ($this->user === null) {
      return null;
    }

    return ID::fromString($this->user->getUuid());
  }

  public function getCursorId(): string {
    return $this->uuid;
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->createdAt;
  }
}
