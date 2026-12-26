<?php

declare(strict_types=1);

namespace Slink\Feed\Domain;

use Doctrine\ORM\Mapping as ORM;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\User\Infrastructure\ReadModel\View\UserView;

#[ORM\Table(name: '`item`')]
#[ORM\Entity]
#[ORM\Index(name: 'idx_item_feed_position', columns: ['feed_id', 'position'])]
#[ORM\Index(name: 'idx_item_feed_added_at', columns: ['feed_id', 'added_at'])]
#[ORM\UniqueConstraint(name: 'unique_item_resource', columns: ['root_id', 'resource_id'])]
#[ORM\UniqueConstraint(name: 'unique_item_group', columns: ['group_id'])]
class Item {
  private function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private string $uuid,

    #[ORM\ManyToOne(targetEntity: Feed::class)]
    #[ORM\JoinColumn(name: 'feed_id', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private Feed $feed,

    #[ORM\ManyToOne(targetEntity: Feed::class)]
    #[ORM\JoinColumn(name: 'root_id', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private Feed $root,

    #[ORM\ManyToOne(targetEntity: ResourceView::class)]
    #[ORM\JoinColumn(name: 'resource_id', referencedColumnName: 'uuid', nullable: true, onDelete: 'CASCADE')]
    private ?ResourceView $resource,

    #[ORM\ManyToOne(targetEntity: Feed::class)]
    #[ORM\JoinColumn(name: 'group_id', referencedColumnName: 'uuid', nullable: true, onDelete: 'CASCADE')]
    private ?Feed $group,

    #[ORM\Column(type: 'float')]
    private float $position,

    #[ORM\ManyToOne(targetEntity: UserView::class)]
    #[ORM\JoinColumn(name: 'added_by', referencedColumnName: 'uuid', nullable: true, onDelete: 'SET NULL')]
    private ?UserView $addedBy,

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTime $addedAt,
  ) {
  }

  /**
   * @throws InvalidArgumentException
   */
  public static function ofResource(
    string $uuid,
    Feed $root,
    ResourceView $resource,
    ?UserView $addedBy,
    float $position,
    DateTime $addedAt,
  ): self {
    $root->ensureAccepts($resource->getType());

    return new self($uuid, $root, $root, $resource, null, $position, $addedBy, $addedAt);
  }

  public function getUuid(): string {
    return $this->uuid;
  }

  public function getRoot(): Feed {
    return $this->root;
  }

  public function isExplore(): bool {
    return $this->root->getType() === FeedType::Explore;
  }

  public function getFeed(): Feed {
    return $this->feed;
  }

  public function getGroup(): ?Feed {
    return $this->group;
  }

  public function getAddedBy(): ?UserView {
    return $this->addedBy;
  }

  public function getResource(): ?ResourceView {
    return $this->resource;
  }

  public function getResourceId(): string {
    return $this->resource?->getUuid() ?? throw new \LogicException('A group has no resource.');
  }

  public function getResourceType(): ResourceType {
    return $this->resource?->getType() ?? throw new \LogicException('A group has no resource type.');
  }

  public function getPosition(): float {
    return $this->position;
  }

  public function getAddedAt(): DateTime {
    return $this->addedAt;
  }

  public function moveTo(float $position): void {
    $this->position = $position;
  }
}
