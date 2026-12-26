<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMediaContent;

use Slink\Media\Domain\Enum\ImageFilter;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetMediaContentQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private ?int $width = null,
    private ?int $height = null,
    private bool $crop = false,
    private ?string $format = null,
    #[Assert\Choice(callback: [ImageFilter::class, 'values'], message: 'Invalid filter.')]
    private ?string $filter = null,
    private ?string $s = null,
    private ?string $mediaId = null,
    private ?string $userId = null,
  ) {
  }

  public function getWidth(): ?int {
    return $this->width;
  }

  public function getHeight(): ?int {
    return $this->height;
  }

  public function isCropped(): bool {
    return $this->crop;
  }

  public function getFormat(): ?string {
    return $this->format;
  }

  public function getFilter(): ?string {
    return $this->filter;
  }

  public function getTransformSignature(): ?string {
    return $this->s;
  }

  public function getMediaId(): ?string {
    return $this->mediaId;
  }

  public function getUserId(): ?string {
    return $this->userId;
  }

  public function withMediaId(string $mediaId): self {
    return new self(
      $this->width,
      $this->height,
      $this->crop,
      $this->format,
      $this->filter,
      $this->s,
      $mediaId,
      $this->userId,
    );
  }

  public function withFormat(?string $format): self {
    return new self(
      $this->width,
      $this->height,
      $this->crop,
      $format,
      $this->filter,
      $this->s,
      $this->mediaId,
      $this->userId,
    );
  }

  public function withUserId(?string $userId): self {
    return new self(
      $this->width,
      $this->height,
      $this->crop,
      $this->format,
      $this->filter,
      $this->s,
      $this->mediaId,
      $userId,
    );
  }

  /**
   * @return array<string, mixed>
   */
  public function getTransformParams(): array {
    return [
      'width' => $this->width,
      'height' => $this->height,
      'crop' => $this->crop,
      'filter' => $this->filter,
    ];
  }
}
