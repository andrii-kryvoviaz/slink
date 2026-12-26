<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UploadMedia;

use Slink\Media\Application\Validator\MediaUpload;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UploadMediaCommand implements CommandInterface {
  use EnvelopedMessage;
  
  public const array ALIASES = ['file' => 'image'];
  
  private ID $id;
  
  /**
   * @param File $file
   * @param bool $isPublic
   * @param string $description
   * @param array<string> $tagIds
   * @param array<string> $collectionIds
   */
  public function __construct(
    #[MediaUpload(mimeTypesMessage: UnsupportedMediaTypeException::TEMPLATE)]
    private File $file,
    
    private bool $isPublic = false,
    
    #[Assert\Length(max: 255)]
    private string $description = '',
    
    #[Assert\All([
      new Assert\Uuid(message: 'Invalid tag ID format')
    ])]
    private array $tagIds = [],
    
    #[Assert\All([
      new Assert\Uuid(message: 'Invalid collection ID format')
    ])]
    private array $collectionIds = [],
  ) {
    $this->id = ID::generate();
  }
  
  /**
   * @return ID
   */
  public function getId(): ID {
    return $this->id;
  }
  
  /**
   * @return File
   */
  public function getFile(): File {
    return $this->file;
  }
  
  /**
   * @return bool
   */
  public function isPublic(): bool {
    return $this->isPublic;
  }
  
  /**
   * @return string
   */
  public function getDescription(): string {
    return $this->description;
  }
  
  /**
   * @return array<string>
   */
  public function getTagIds(): array {
    return $this->tagIds;
  }
  
  /**
   * @return array<string>
   */
  public function getCollectionIds(): array {
    return $this->collectionIds;
  }
}