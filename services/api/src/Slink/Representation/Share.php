<?php

declare(strict_types=1);

namespace Slink\Representation;

use DateTimeInterface;
use Slink\Media\Domain\Enum\ImageFilter;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Serializer\Attribute\Groups;

final class Share implements CursorAwareInterface {
  private readonly Variant $target;

  public function __construct(
    private readonly ShareView $view,
    private readonly string $url,
    private readonly ?Card $card,
  ) {
    $this->target = TargetPath::fromString($this->view->getTargetPath())->variant();
  }

  #[Groups(['public'])]
  public string $shareId {
    get => $this->view->getId();
  }

  #[Groups(['public'])]
  public string $shareUrl {
    get => $this->url;
  }

  #[Groups(['public'])]
  public ?string $shortCode {
    get => $this->view->getShortCode();
  }

  #[Groups(['public'])]
  public ResourceType $type {
    get => $this->view->getResourceType();
  }

  #[Groups(['public'])]
  public bool $isPublished {
    get => $this->view->isPublished();
  }

  #[Groups(['public'])]
  public ?DateTime $expiresAt {
    get => $this->view->getExpiresAt();
  }

  #[Groups(['public'])]
  public bool $isExpired {
    get {
      $expires = $this->view->getExpiresAt();
      return $expires !== null && $expires->isBeforeEquals(DateTime::now());
    }
  }

  #[Groups(['public'])]
  public bool $requiresPassword {
    get => $this->view->getPassword() !== null;
  }

  #[Groups(['public'])]
  public DateTime $createdAt {
    get => $this->view->getCreatedAt();
  }

  /** @var array{id: string, name: string, previewUrl: ?string, format?: string, width?: ?int, height?: ?int, poster?: string} */
  #[Groups(['public'])]
  public array $shareable {
    get {
      $id = $this->view->getResourceId();

      if ($this->card === null) {
        return ['id' => $id, 'name' => $id, 'previewUrl' => null];
      }

      $shareable = ['id' => $id, 'name' => $this->card->title, 'previewUrl' => $this->card->cover];

      if ($this->card->format === null) {
        return $shareable;
      }

      $shareable = [
        ...$shareable,
        'format' => $this->card->format,
        'width' => $this->card->width,
        'height' => $this->card->height,
      ];

      if ($this->card->poster === null) {
        return $shareable;
      }

      return [...$shareable, 'poster' => $this->card->poster];
    }
  }

  /** @var array{width: ?int, height: ?int, filter: ?string, format: ?string} */
  #[Groups(['public'])]
  public array $variant {
    get => [
      'width' => $this->size('width') ?? $this->card?->width,
      'height' => $this->size('height') ?? $this->card?->height,
      'filter' => ImageFilter::tryFrom((string) ($this->target->parameters['filter'] ?? ''))?->value,
      'format' => $this->format() ?? $this->card?->format,
    ];
  }

  private function size(string $name): ?int {
    $value = $this->target->parameters[$name] ?? null;

    if (!is_int($value)) {
      return null;
    }

    return $value;
  }

  private function format(): ?string {
    if ($this->target->extension === null) {
      return null;
    }

    return strtolower($this->target->extension);
  }

  public function getCursorId(): string {
    return $this->view->getCursorId();
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->view->getCursorTimestamp();
  }
}
