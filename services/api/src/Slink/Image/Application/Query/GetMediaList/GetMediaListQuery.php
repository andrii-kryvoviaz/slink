<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetMediaList;

use Slink\Image\Application\Query\GetImageList\GetImageListQuery;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetMediaListQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private GetImageListQuery $query,
  ) {
  }

  public function getQuery(): GetImageListQuery {
    return $this->query;
  }
}
