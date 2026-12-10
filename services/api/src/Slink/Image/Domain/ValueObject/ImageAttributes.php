<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\AbstractCompoundValueObject;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\EscapedString;
use Slink\Shared\Domain\ValueObject\MutableValueObject;
use Slink\Shared\Domain\ValueObject\SanitizableValueObject;
use Slink\Shared\Infrastructure\Attribute\Groups;
use Slink\Shared\Infrastructure\Attribute\Sanitize;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Embeddable]
final readonly class ImageAttributes extends AbstractCompoundValueObject implements SanitizableValueObject {
  use MutableValueObject;
  
  /**
   * @param string $fileName
   * @param string $description
   * @param bool $isPublic
   * @param DateTime $createdAt
   * @param DateTime|null $updatedAt
   * @param int|null $views
   * @param string $alt
   */
  private function __construct(
    #[ORM\Column(type: 'string')]
    #[Groups(['public'])]
    #[SerializedName('fileName')]
    private string $fileName,
    
    #[ORM\Column(type: 'string')]
    #[Groups(['public'])]
    #[Sanitize]
    private string $description,
    
    #[ORM\Column(type: 'boolean')]
    #[Groups(['public'])]
    #[SerializedName('isPublic')]
    private bool $isPublic,
    
    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['public'])]
    #[SerializedName('createdAt')]
    private DateTime $createdAt,
    
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[SerializedName('updatedAt')]
    private ?DateTime $updatedAt,
    
    #[ORM\Column(type: 'integer')]
    #[Groups(['public'])]
    private ?int $views = 0,
    
    #[ORM\Column(type: 'string', options: ['default' => ''])]
    #[Groups(['public'])]
    #[Sanitize]
    private string $alt = '',
  ) {
  }
  
  /**
   * @param string $fileName
   * @param string $description
   * @param bool $isPublic
   * @param DateTime|null $createdAt
   * @param DateTime|null $updatedAt
   * @param int|null $views
   * @param string $alt
   * @return self
   * @throws DateTimeException
   */
  public static function create(
    string $fileName,
    string $description,
    bool $isPublic,
    ?DateTime $createdAt = null,
    ?DateTime $updatedAt = null,
    ?int $views = 0,
    string $alt = '',
  ): self {
    return new self($fileName, $description, $isPublic, $createdAt ?? DateTime::now(), $updatedAt, $views, $alt);
  }
  
  /**
   * @return string
   */
  public function getFileName(): string {
    return $this->fileName;
  }

  public function key(): Key {
    return Key::parse($this->fileName);
  }
  
  /**
   * @return string
   */
  public function getDescription(): string {
    return $this->description;
  }
  
  /**
   * @return string
   */
  public function getAlt(): string {
    return $this->alt;
  }
  
  /**
   * @return bool
   */
  public function isPublic(): bool {
    return $this->isPublic;
  }
  
  /**
   * @return DateTime
   */
  public function getCreatedAt(): DateTime {
    return $this->createdAt;
  }
  
  public function getUpdatedAt(): ?DateTime {
    return $this->updatedAt;
  }
  
  public function getViews(): ?int {
    return $this->views;
  }
  
  public function getExtension(): string {
    return pathinfo($this->fileName, PATHINFO_EXTENSION);
  }
  
  public function addView(): self {
    return new self(
      $this->fileName,
      $this->description,
      $this->isPublic,
      $this->createdAt,
      $this->updatedAt,
      $this->views + 1,
      $this->alt,
    );
  }

  public function sanitize(): static {
    return new self(
      $this->fileName,
      EscapedString::fromString($this->description)->getValue(),
      $this->isPublic,
      $this->createdAt,
      $this->updatedAt,
      $this->views,
      EscapedString::fromString($this->alt)->getValue(),
    );
  }

  public function toPayload(): array {
    return [
      'fileName' => $this->fileName,
      'description' => $this->description,
      'alt' => $this->alt,
      'isPublic' => $this->isPublic,
      'createdAt' => $this->createdAt->toString(),
      'updatedAt' => $this->updatedAt?->toString(),
      'views' => $this->views,
    ];
  }
  
  /**
   * @throws DateTimeException
   */
  public static function fromPayload(array $payload): static {
    return new self(
      $payload['fileName'],
      $payload['description'],
      $payload['isPublic'],
      DateTime::fromString($payload['createdAt']),
      isset($payload['updatedAt']) ? DateTime::fromString($payload['updatedAt']) : null,
      $payload['views'],
      (string) ($payload['alt'] ?? ''),
    );
  }
  
  public function withDescription(?string $description): self {
    return $this->markForUpdate('description', $description);
  }

  public function withAlt(?string $alt): self {
    return $this->markForUpdate('alt', $alt);
  }

  public function withIsPublic(?bool $isPublic): self {
    return $this->markForUpdate('isPublic', $isPublic);
  }
}
