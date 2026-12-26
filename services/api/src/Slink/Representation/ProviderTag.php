<?php

declare(strict_types=1);

namespace Slink\Representation;

enum ProviderTag: string {
  case Image = 'image';
  case Bookmark = 'bookmark';
  case Collection = 'collection';
  case CollectionItem = 'collection_item';
}
