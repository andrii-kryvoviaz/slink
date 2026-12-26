<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\MutableValueObject;

#[ORM\Embeddable]
final readonly class MediaAttributes extends AbstractValueObject {
  use MutableValueObject;
  
  /**
   * @param string $fileName
   * @param string $description
   * @param DateTime|null $updatedAt
   * @param string $alt
   */
  private function __construct(
    #[ORM\Column(type: 'string')]
    private string $fileName,
    
    #[ORM\Column(type: 'string')]
    private string $description,
    
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTime $updatedAt,
    
    #[ORM\Column(type: 'string', options: ['default' => ''])]
    private string $alt = '',
  ) {
  }
  
  /**
   * @param string $fileName
   * @param string $description
   * @param DateTime|null $updatedAt
   * @param string $alt
   * @return self
   */
  public static function create(
    string $fileName,
    string $description,
    ?DateTime $updatedAt = null,
    string $alt = '',
  ): self {
    return new self($fileName, $description, $updatedAt, $alt);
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
  
  public function getUpdatedAt(): ?DateTime {
    return $this->updatedAt;
  }
  
  public function getExtension(): string {
    return pathinfo($this->fileName, PATHINFO_EXTENSION);
  }
  
  public function withDescription(?string $description): self {
    return $this->markForUpdate('description', $description);
  }

  public function withAlt(?string $alt): self {
    return $this->markForUpdate('alt', $alt);
  }

  public function withUpdatedAt(?DateTime $updatedAt): self {
    return $this->markForUpdate('updatedAt', $updatedAt);
  }
}
