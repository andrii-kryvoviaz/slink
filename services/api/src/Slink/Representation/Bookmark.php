<?php

declare(strict_types=1);

namespace Slink\Representation;

use DateTimeInterface;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Representation\Contract\RepresentationInterface;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Serializer\Attribute\Groups;

final class Bookmark implements RepresentationInterface, CursorAwareInterface {
  public function __construct(
    private readonly BookmarkView $bookmark,
    private readonly Data $data = new Data(),
  ) {
  }

  public function getType(): string {
    return BookmarkView::class;
  }

  #[Groups(['public'])]
  public string $id {
    get => $this->bookmark->getId();
  }

  #[Groups(['public'])]
  public DateTime $createdAt {
    get => $this->bookmark->getCreatedAt();
  }

  /** @var array<string, mixed> */
  #[Groups(['public'])]
  public array $image {
    get => $this->data->get('images', $this->bookmark->getResourceId()) ?? ['id' => $this->bookmark->getResourceId()];
  }

  public function getCursorId(): string {
    return $this->bookmark->getCursorId();
  }

  public function getCursorTimestamp(): DateTimeInterface {
    return $this->bookmark->getCursorTimestamp();
  }
}
