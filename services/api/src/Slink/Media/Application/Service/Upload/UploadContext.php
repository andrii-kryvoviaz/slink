<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload;

use Slink\Feed\Domain\Feed;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Format\Format;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\ValueObject\UserPreferences;
use Symfony\Component\HttpFoundation\File\File;

final class UploadContext {
  private ?UserPreferences $preferences = null;

  private ?Key $key = null;

  private ?Checksum $checksum = null;

  private ?MediaMetadata $metadata = null;

  private bool $isPublic = false;

  private ?bool $stripExifMetadata = null;

  private ?License $license = null;

  /** @var list<Feed> */
  private array $collections = [];

  /**
   * @param array<string> $tagIds
   * @param array<string> $collectionIds
   */
  public function __construct(
    private readonly ID $id,
    private readonly ?ID $userId,
    private readonly bool $requestedPublic,
    private readonly ?string $description,
    private readonly array $tagIds,
    private readonly array $collectionIds,
    private File $file,
    private Format $format,
  ) {
  }

  public function withPreferences(UserPreferences $preferences): self {
    $clone = clone $this;
    $clone->preferences = $preferences;

    return $clone;
  }

  public function withFile(File $file, Format $format): self {
    $clone = clone $this;
    $clone->file = $file;
    $clone->format = $format;

    return $clone;
  }

  public function withChecksum(Checksum $checksum): self {
    $clone = clone $this;
    $clone->checksum = $checksum;

    return $clone;
  }

  public function withDescribed(Key $key, MediaMetadata $metadata): self {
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
   * @param list<Feed> $collections
   */
  public function withCollections(array $collections): self {
    $clone = clone $this;
    $clone->collections = $collections;

    return $clone;
  }

  public function id(): ID {
    return $this->id;
  }

  public function type(): ResourceType {
    return $this->format->type();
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
   * @return list<Feed>
   */
  public function collections(): array {
    return $this->collections;
  }

  public function format(): Format {
    return $this->format;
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

  public function preview(): string {
    return $this->metadata()->getKind()->preview($this->key()->toString());
  }

  public function checksum(): ?Checksum {
    return $this->checksum;
  }

  public function metadata(): MediaMetadata {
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

  public function attributes(): MediaAttributes {
    return MediaAttributes::create($this->key()->toString(), $this->description ?? '');
  }
}
