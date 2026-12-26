<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\Shared\Infrastructure\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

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
    #[Groups(['public'])]
    private int     $size,

    #[ORM\Column(type: 'string')]
    #[Groups(['public'])]
    #[SerializedName('mimeType')]
    private string  $mimeType,

    #[ORM\Column(type: 'kind')]
    private Kind    $kind,

    #[ORM\Column(type: 'string', length: 40, nullable: true)]
    #[SerializedName('sha1Hash')]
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

  #[Groups(['public'])]
  public function getWidth(): ?int {
    return $this->kind->facts()['width'] ?? null;
  }

  #[Groups(['public'])]
  public function getHeight(): ?int {
    return $this->kind->facts()['height'] ?? null;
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

  /**
   * @return array{size: int, mimeType: string, width?: int, height?: int, sha1Hash: ?string}
   */
  public function toPayload(): array {
    return [
      'size' => $this->size,
      'mimeType' => $this->mimeType,
      ...$this->kind->facts(),
      'sha1Hash' => $this->sha1Hash,
    ];
  }

  /**
   * @return array<string, int|string|null>
   */
  #[\Override]
  public function jsonSerialize(): array {
    return [
      'size' => $this->size,
      'mime_type' => $this->mimeType,
      ...$this->kind->facts(),
      'sha1_hash' => $this->sha1Hash,
    ];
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
