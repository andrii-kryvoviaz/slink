<?php

declare(strict_types=1);

namespace Slink\Representation;

use DateTimeInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Serializer\Attribute\Groups;

final class Share implements CursorAwareInterface {
  /**
   * @var array{width: ?int, height: ?int, filter: ?string, format: ?string}
   */
  private readonly array $parsedTarget;

  public function __construct(
    private readonly ShareView $view,
    private readonly string $url,
    private readonly ?Card $card,
  ) {
    $this->parsedTarget = self::parseTargetPath($this->view->getTargetPath());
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

  /** @var array{id: string, name: string, previewUrl: ?string, format?: string, width?: ?int, height?: ?int} */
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

      return [
        ...$shareable,
        'format' => $this->card->format,
        'width' => $this->card->width,
        'height' => $this->card->height,
      ];
    }
  }

  /** @var array{width: ?int, height: ?int, filter: ?string, format: ?string} */
  #[Groups(['public'])]
  public array $variant {
    get => [
      'width' => $this->parsedTarget['width'] ?? $this->card?->width,
      'height' => $this->parsedTarget['height'] ?? $this->card?->height,
      'filter' => $this->parsedTarget['filter'],
      'format' => $this->parsedTarget['format'] ?? $this->card?->format,
    ];
  }

  /**
   * @return array{width: ?int, height: ?int, filter: ?string, format: ?string}
   */
  private static function parseTargetPath(string $path): array {
    $parts = parse_url($path);
    $pathOnly = $parts['path'] ?? '';
    $query = [];

    if (isset($parts['query'])) {
      parse_str($parts['query'], $query);
    }

    $format = null;
    if (preg_match('/\.([a-zA-Z0-9]+)$/', $pathOnly, $match) === 1) {
      $format = strtolower($match[1]);
    }

    $filter = isset($query['filter']) && is_string($query['filter']) ? $query['filter'] : null;
    if ($filter === 'none' || $filter === '') {
      $filter = null;
    }

    return [
      'width' => isset($query['width']) ? (int) $query['width'] : null,
      'height' => isset($query['height']) ? (int) $query['height'] : null,
      'filter' => $filter,
      'format' => $format,
    ];
  }

  public function getCursorId(): string {
    return $this->view->getCursorId();
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->view->getCursorTimestamp();
  }
}
