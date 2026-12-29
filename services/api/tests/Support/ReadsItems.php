<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\FileSystem\FileStream;

trait ReadsItems {
  private static function bodyOf(Item $item): string {
    self::assertInstanceOf(FileStream::class, $item->resource);
    $body = (string) \stream_get_contents($item->resource->resource(), offset: 0);
    self::assertSame(\strlen($body), $item->resource->size());

    return $body;
  }
}
