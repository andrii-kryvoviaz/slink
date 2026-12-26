<?php

declare(strict_types=1);

namespace Slink\Comment\Infrastructure\ReadModel\View;

use Doctrine\ORM\Mapping as ORM;
use Slink\Comment\Infrastructure\ReadModel\Repository\CommentRepository;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\VersionedView;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Table(name: '`comment`')]
#[ORM\Entity(repositoryClass: CommentRepository::class)]
#[ORM\Index(columns: ['resource_id', 'created_at'], name: 'idx_comment_resource_created')]
#[ORM\Index(columns: ['user_id'], name: 'idx_comment_user')]
#[ORM\Index(columns: ['referenced_comment_id'], name: 'idx_comment_referenced')]
class CommentView extends AbstractView {
  use VersionedView;

  #[ORM\ManyToOne(targetEntity: CommentView::class)]
  #[ORM\JoinColumn(name: 'referenced_comment_id', referencedColumnName: 'uuid', nullable: true)]
  private ?CommentView $referencedComment = null;

  public function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private string $uuid,

    #[ORM\ManyToOne(targetEntity: ResourceView::class)]
    #[ORM\JoinColumn(name: 'resource_id', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private readonly ResourceView $resource,

    #[ORM\ManyToOne(targetEntity: UserView::class, fetch: 'EAGER')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'uuid', nullable: false)]
    #[Groups(['public'])]
    #[SerializedName('author')]
    private readonly UserView $user,

    #[ORM\Column(type: 'text')]
    private string $content,

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['public'])]
    private readonly DateTime $createdAt,

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['public'])]
    private ?DateTime $updatedAt = null,

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTime $deletedAt = null,
  ) {
  }

  public function setReferencedComment(?CommentView $referencedComment): void {
    $this->referencedComment = $referencedComment;
  }

  #[Groups(['public'])]
  #[SerializedName('id')]
  public function getId(): string {
    return $this->uuid;
  }

  public function getResource(): ResourceView {
    return $this->resource;
  }

  public function getResourceId(): string {
    return $this->resource->getUuid();
  }

  public function getUser(): ?UserView {
    if ($this->user->isDeleted()) {
      return null;
    }

    return $this->user;
  }

  public function getAuthorId(): string {
    return $this->user->getUuid();
  }

  public function getUserId(): ?string {
    return $this->getUser()?->getUuid();
  }

  public function getReferencedComment(): ?CommentView {
    return $this->referencedComment;
  }

  /**
   * @return array<string, mixed>|null
   */
  #[Groups(['public'])]
  #[SerializedName('referencedComment')]
  public function getReferencedCommentSummary(): ?array {
    if ($this->referencedComment === null) {
      return null;
    }

    $author = $this->referencedComment->getUser();

    return [
      'id' => $this->referencedComment->getId(),
      'author' => $author === null ? null : [
        'id' => $author->getUuid(),
        'displayName' => $author->getDisplayName(),
      ],
      'isDeleted' => $this->referencedComment->isDeleted(),
      'text' => $this->referencedComment->getText(),
    ];
  }

  public function getContent(): string {
    return $this->content;
  }

  #[Groups(['public'])]
  #[SerializedName('text')]
  public function getText(): string {
    if ($this->isDeleted()) {
      return '[deleted]';
    }

    return $this->content;
  }

  public function getCreatedAt(): DateTime {
    return $this->createdAt;
  }

  public function getUpdatedAt(): ?DateTime {
    return $this->updatedAt;
  }

  public function getDeletedAt(): ?DateTime {
    return $this->deletedAt;
  }

  #[Groups(['public'])]
  #[SerializedName('isDeleted')]
  public function isDeleted(): bool {
    return $this->deletedAt !== null;
  }

  #[Groups(['public'])]
  #[SerializedName('isEdited')]
  public function isEdited(): bool {
    return $this->updatedAt !== null && !$this->isDeleted();
  }

  public function updateContent(string $content, DateTime $updatedAt): void {
    $this->content = $content;
    $this->updatedAt = $updatedAt;
  }

  public function markAsDeleted(DateTime $deletedAt): void {
    $this->deletedAt = $deletedAt;
  }
}
