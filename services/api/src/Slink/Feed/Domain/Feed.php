<?php

declare(strict_types=1);

namespace Slink\Feed\Domain;

use Doctrine\ORM\Mapping as ORM;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Exception\NestingException;
use Slink\Feed\Domain\ValueObject\Name;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Exception\InvalidArgumentException;

#[ORM\Table(name: '`feed`')]
#[ORM\Entity]
class Feed {
  private const int DEPTH = 1;

  private function __construct(
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private string $uuid,

    #[ORM\Column(type: 'string', length: 16, enumType: FeedType::class)]
    private FeedType $type,

    #[ORM\ManyToOne(targetEntity: Feed::class)]
    #[ORM\JoinColumn(name: 'root_id', referencedColumnName: 'uuid', nullable: true, onDelete: 'CASCADE')]
    private ?Feed $root = null,

    #[ORM\Column(type: 'string', length: 105, nullable: true)]
    private ?string $name = null,
  ) {
  }

  public static function explore(string $uuid): self {
    return new self($uuid, FeedType::Explore);
  }

  public static function collection(string $uuid): self {
    return new self($uuid, FeedType::Collection);
  }

  /**
   * @throws NestingException
   */
  public static function group(string $uuid, Name $name, Feed $parent): self {
    if (!$parent->nests()) {
      throw new NestingException();
    }

    return new self($uuid, FeedType::Group, $parent->rootFeed(), $name->toString());
  }

  public function getUuid(): string {
    return $this->uuid;
  }

  public function getType(): FeedType {
    return $this->type;
  }

  public function getName(): ?string {
    return $this->name;
  }

  public function rootFeed(): self {
    return $this->root ?? $this;
  }

  public function scope(): ?string {
    if ($this->type === FeedType::Collection) {
      return $this->uuid;
    }

    return null;
  }

  public function nests(): bool {
    return $this->depth() < self::DEPTH;
  }

  /**
   * @throws InvalidArgumentException
   */
  public function ensureAccepts(ResourceType $type): void {
    if ($this->rootFeed()->type === FeedType::Explore || $type->isMedia()) {
      return;
    }

    throw new InvalidArgumentException('Only images and videos can be added to a collection.', 'resourceIds');
  }

  public function rename(Name $name): void {
    $this->name = $name->toString();
  }

  private function depth(): int {
    if ($this->root === null) {
      return 0;
    }

    return 1;
  }
}
