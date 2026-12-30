<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;
use Slink\Media\Domain\Enum\Poster;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

#[ORM\Embeddable]
final readonly class MediaMetadata extends AbstractValueObject {

  /**
   * @param int $size
   * @param string $mimeType
   * @param Kind $kind
   * @param string|null $sha1Hash
   */
  public function __construct(
    #[ORM\Column(type: 'integer')]
    private int     $size,

    #[ORM\Column(type: 'string')]
    private string  $mimeType,

    #[ORM\Column(type: 'kind')]
    private Kind    $kind,

    #[ORM\Column(type: 'string', length: 40, nullable: true)]
    private ?string $sha1Hash = null,
  ) {
  }

  /**
   * @return int
   */
  public function getSize(): int {
    return $this->size;
  }

  /**
   * @return string
   */
  public function getMimeType(): string {
    return $this->mimeType;
  }

  /**
   * @return Kind
   */
  public function getKind(): Kind {
    return $this->kind;
  }

  /**
   * @return string|null
   */
  public function getSha1Hash(): ?string {
    return $this->sha1Hash;
  }

  /**
   * @param string $sha1Hash
   * @return self
   */
  public function withHash(string $sha1Hash): self {
    return clone($this, ['sha1Hash' => $sha1Hash]);
  }

  public function withPoster(Poster $poster): self {
    if (!$this->kind instanceof Video) {
      throw new \LogicException('Only a video has a poster.');
    }

    return clone($this, ['kind' => $this->kind->withPoster($poster)]);
  }

  #[\Override]
  public function equals(?AbstractValueObject $other): bool {
    if (!$other instanceof self) {
      return false;
    }

    return $this->size === $other->size
      && $this->mimeType === $other->mimeType
      && $this->sha1Hash === $other->sha1Hash
      && $this->kind->type() === $other->kind->type()
      && $this->kind->facts() === $other->kind->facts();
  }
}
