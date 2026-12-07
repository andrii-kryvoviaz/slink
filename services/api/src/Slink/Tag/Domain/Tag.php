<?php

declare(strict_types=1);

namespace Slink\Tag\Domain;

use Slink\Shared\Domain\AbstractAggregateRoot;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Event\TagWasCreated;
use Slink\Tag\Domain\Event\TagWasDeleted;
use Slink\Tag\Domain\Event\TagWasMoved;
use Slink\Tag\Domain\Exception\InvalidTagMoveException;
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Slink\Tag\Domain\ValueObject\TagName;
use Slink\Tag\Domain\ValueObject\TagParent;
use Slink\Tag\Domain\ValueObject\TagPath;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;

final class Tag extends AbstractAggregateRoot {
  private ID $userId;
  private TagName $name;
  private ?TagPath $path = null;
  private ?ID $parentId;
  private ?DateTime $createdAt = null;
  private ?DateTime $updatedAt = null;

  public static function create(
    ID         $id,
    ID         $userId,
    TagName    $name,
    ?TagParent $parent = null,
  ): self {
    if ($parent !== null && !$parent->userId->equals($userId)) {
      throw new TagAccessDeniedException();
    }

    $path = TagPath::under($parent, $name);

    $now = DateTime::now();
    $tag = new self($id);
    $tag->recordThat(new TagWasCreated($id, $userId, $name, $path, $parent?->id, $now));

    return $tag;
  }

  public static function fromView(TagView $view): self {
    $tag = new self(ID::fromString($view->getUuid()));
    $tag->userId = ID::fromString($view->getUserId());
    $tag->name = TagName::fromString($view->getName());
    $tag->path = TagPath::fromString($view->getPath());
    $tag->parentId = ID::fromUnknown($view->getParentId());
    $tag->createdAt = $view->getCreatedAt();
    $tag->updatedAt = $view->getUpdatedAt();

    return $tag;
  }

  public function move(?TagParent $parent): void {
    if ($parent !== null) {
      $this->guard($parent);
    }

    $now = DateTime::now();
    $this->recordThat(new TagWasMoved(
      $this->aggregateRootId(),
      $parent?->id,
      TagPath::under($parent, $this->name),
      $now,
    ));
  }

  private function guard(TagParent $parent): void {
    if (!$this->isOwnedBy($parent->userId)) {
      throw new TagAccessDeniedException();
    }

    if ($parent->id->equals($this->aggregateRootId())) {
      throw new InvalidTagMoveException('Cannot move a tag to itself');
    }

    if ($parent->descends($this->aggregateRootId())) {
      throw new InvalidTagMoveException('Cannot move a tag to one of its descendants');
    }
  }

  /**
   * @param array<string> $directChildIds
   */
  public function delete(array $directChildIds = []): void {
    $this->recordThat(new TagWasDeleted($this->aggregateRootId(), $this->userId->toString(), $directChildIds));
  }

  public function applyTagWasCreated(TagWasCreated $event): void {
    $this->userId = $event->userId;
    $this->name = $event->name;
    $this->path = $event->path;
    $this->parentId = $event->parentId;
    $this->createdAt = $event->createdAt ?? DateTime::now();
    $this->updatedAt = $event->createdAt ?? DateTime::now();
  }

  public function applyTagWasMoved(TagWasMoved $event): void {
    $this->parentId = $event->newParentId;
    $this->path = $event->newPath ?? $this->path;
    $this->updatedAt = $event->updatedAt ?? DateTime::now();
  }

  public function getUserId(): ID {
    return $this->userId;
  }

  public function getName(): TagName {
    return $this->name;
  }

  public function getPath(): TagPath {
    return $this->path ?? TagPath::fromString('#');
  }

  public function getParentId(): ?ID {
    return $this->parentId;
  }

  public function isOwnedBy(ID $userId): bool {
    return $this->userId->equals($userId);
  }

  public function hasParent(): bool {
    return $this->parentId !== null;
  }

  public function isRoot(): bool {
    return $this->parentId === null;
  }

  public function getCreatedAt(): ?DateTime {
    return $this->createdAt;
  }

  public function getUpdatedAt(): ?DateTime {
    return $this->updatedAt;
  }
}
