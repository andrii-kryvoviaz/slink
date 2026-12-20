<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Resource;

use DateTimeInterface;
use Slink\Bookmark\Domain\ValueObject\BookmarkStatus;
use Slink\Image\Domain\Enum\License;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Application\Resource\ResourceInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ResourceData;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Serializer\Attribute\Groups;

final class ImageResource implements ResourceInterface, CursorAwareInterface {
  public function __construct(
    private readonly ImageView    $image,
    private readonly ResourceData $data = new ResourceData(),
    private readonly Viewer       $viewer = new Viewer(),
  ) {
  }

  public function getType(): string {
    return ImageView::class;
  }

  #[Groups(['public'])]
  public string $id {
    get => $this->image->getUuid();
  }

  #[Groups(['feed'])]
  public string $position {
    get => $this->image->getPosition();
  }

  #[Groups(['public'])]
  public UserView|GuestUser $owner {
    get => $this->image->getOwner();
  }

  #[Groups(['public'])]
  public ?string $url {
    get {
      $url = $this->data->get('urls', $this->image->getUuid());

      return is_string($url) ? $url : null;
    }
  }

  /**
   * @var array{
   *   fileName: string,
   *   description: string,
   *   alt: string,
   *   isPublic: bool,
   *   createdAt: DateTime,
   *   views: int|null
   * }
   */
  #[Groups(['public'])]
  public array $attributes {
    get => [
      'fileName' => $this->image->getAttributes()->getFileName(),
      'description' => $this->image->getAttributes()->getDescription(),
      'alt' => $this->image->getAttributes()->getAlt(),
      'isPublic' => $this->image->getAttributes()->isPublic(),
      'createdAt' => $this->image->getAttributes()->getCreatedAt(),
      'views' => $this->image->getAttributes()->getViews(),
    ];
  }

  /**
   * @var array{
   *   size: int,
   *   mimeType: string,
   *   width: int,
   *   height: int
   * }|null
   */
  #[Groups(['public'])]
  public ?array $metadata {
    get {
      $metadata = $this->image->getMetadata();
      if ($metadata === null) {
        return null;
      }

      return [
        'size' => $metadata->getSize(),
        'mimeType' => $metadata->getMimeType(),
        'width' => $metadata->getWidth(),
        'height' => $metadata->getHeight(),
      ];
    }
  }

  /** @var array<string, mixed> */
  #[Groups(['license'])]
  public array $license {
    get => ($this->image->getLicense() ?? License::AllRightsReserved)->toArray();
  }

  #[Groups(['bookmark'])]
  public int $bookmarkCount {
    get => $this->bookmarkStatus()->bookmarkCount;
  }

  #[Groups(['bookmark'])]
  public bool $isBookmarked {
    get => $this->bookmarkStatus()->isBookmarked;
  }

  /** @var array<array{id: string, name: string}> */
  #[Groups(['collection'])]
  public array $collections {
    get => $this->data->get('collections', $this->image->getUuid(), []);
  }

  /** @var array<string> */
  #[Groups(['tag'])]
  public array $tags {
    get {
      if (!$this->viewer->owns($this->image)) {
        return [];
      }

      return $this->image->getTags()->toArray();
    }
  }

  private function bookmarkStatus(): BookmarkStatus {
    $status = $this->data->get('bookmarks', $this->image->getUuid());

    if ($status instanceof BookmarkStatus) {
      return $status;
    }

    return new BookmarkStatus(isBookmarked: false, bookmarkCount: 0);
  }

  public function getCursorId(): string {
    return $this->image->getCursorId();
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->image->getCursorTimestamp();
  }
}
