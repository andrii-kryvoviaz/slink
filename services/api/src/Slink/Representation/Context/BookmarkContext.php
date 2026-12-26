<?php

declare(strict_types=1);

namespace Slink\Representation\Context;

use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;

final readonly class BookmarkContext extends AbstractContext {
  /**
   * @param array<string> $groups
   * @param array<string> $imageIds
   */
  public function __construct(
    array          $groups = ['public'],
    public array   $imageIds = [],
    public ?string $viewerUserId = null,
  ) {
    parent::__construct($groups);
  }

  /**
   * @param iterable<BookmarkView> $bookmarks
   */
  public function withBookmarks(iterable $bookmarks): self {
    $imageIds = [];

    foreach ($bookmarks as $bookmark) {
      $imageIds[] = $bookmark->getResourceId();
    }

    return new self($this->getGroups(), $imageIds, $this->viewerUserId);
  }
}
