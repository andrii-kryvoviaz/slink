<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload;

use Slink\Collection\Domain\Collection;
use Slink\Image\Application\Command\UploadImage\UploadImageCommand;
use Slink\Image\Domain\Enum\License;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Domain\ValueObject\ImageMetadata;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\ValueObject\UserPreferences;
use Symfony\Component\HttpFoundation\File\File;

final class UploadContext {
  private ?UserPreferences $preferences = null;

  private ?Key $key = null;

  private ?Checksum $checksum = null;

  private ?ImageMetadata $metadata = null;

  private bool $isPublic = false;

  private ?bool $stripExifMetadata = null;

  private ?License $license = null;

  /** @var list<Collection> */
  private array $collections = [];

  /**
   * @param array<string> $tagIds
   * @param array<string> $collectionIds
   */
  private function __construct(
    private readonly ID $id,
    private readonly ?ID $userId,
    private readonly bool $requestedPublic,
    private readonly ?string $description,
    private readonly array $tagIds,
    private readonly array $collectionIds,
    private File $file,
  ) {
  }

  public static function fromCommand(UploadImageCommand $command, ?string $userId): self {
    return new self(
      id: $command->getId(),
      userId: $userId !== null ? ID::fromString($userId) : null,
      requestedPublic: $command->isPublic(),
      description: $command->getDescription(),
      tagIds: $command->getTagIds(),
      collectionIds: $command->getCollectionIds(),
      file: $command->getImageFile(),
    );
  }

  public function withPreferences(UserPreferences $preferences): self {
    $clone = clone $this;
    $clone->preferences = $preferences;

    return $clone;
  }

  public function withFile(File $file): self {
    $clone = clone $this;
    $clone->file = $file;

    return $clone;
  }

  public function withChecksum(Checksum $checksum): self {
    $clone = clone $this;
    $clone->checksum = $checksum;

    return $clone;
  }

  public function withDescribed(Key $key, ImageMetadata $metadata): self {
    $clone = clone $this;
    $clone->key = $key;
    $clone->metadata = $metadata;

    return $clone;
  }

  public function withVisibility(bool $isPublic): self {
    $clone = clone $this;
    $clone->isPublic = $isPublic;

    return $clone;
  }

  public function withStripExifMetadata(bool $stripExifMetadata): self {
    $clone = clone $this;
    $clone->stripExifMetadata = $stripExifMetadata;

    return $clone;
  }

  public function withLicense(?License $license): self {
    $clone = clone $this;
    $clone->license = $license;

    return $clone;
  }

  /**
   * @param list<Collection> $collections
   */
  public function withCollections(array $collections): self {
    $clone = clone $this;
    $clone->collections = $collections;

    return $clone;
  }

  public function id(): ID {
    return $this->id;
  }

  public function userId(): ?ID {
    return $this->userId;
  }

  public function requestedPublic(): bool {
    return $this->requestedPublic;
  }

  public function description(): ?string {
    return $this->description;
  }

  /**
   * @return array<string>
   */
  public function tagIds(): array {
    return $this->tagIds;
  }

  /**
   * @return array<string>
   */
  public function collectionIds(): array {
    return $this->collectionIds;
  }

  /**
   * @return list<Collection>
   */
  public function collections(): array {
    return $this->collections;
  }

  public function file(): File {
    return $this->file;
  }

  public function preferences(): UserPreferences {
    return $this->preferences ?? throw new \LogicException('preferences not loaded');
  }

  public function key(): Key {
    return $this->key ?? throw new \LogicException('key not resolved');
  }

  public function checksum(): ?Checksum {
    return $this->checksum;
  }

  public function metadata(): ImageMetadata {
    return $this->metadata ?? throw new \LogicException('metadata not resolved');
  }

  public function isPublic(): bool {
    return $this->isPublic;
  }

  public function stripExifMetadata(): bool {
    return $this->stripExifMetadata ?? throw new \LogicException('stripExifMetadata not resolved');
  }

  public function license(): ?License {
    return $this->license;
  }

  /**
   * @throws DateTimeException
   */
  public function attributes(): ImageAttributes {
    return ImageAttributes::create($this->key()->toString(), $this->description ?? '', $this->isPublic);
  }
}
