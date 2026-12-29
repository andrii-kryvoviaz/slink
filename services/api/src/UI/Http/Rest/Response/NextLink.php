<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use Slink\Shared\Application\Http\Collection;
use Symfony\Component\HttpFoundation\Request;

final readonly class NextLink {
  public static function of(Request $request, Collection $collection): ?string {
    if ($collection->page === null) {
      return self::cursor($request, $collection->nextCursor);
    }

    if ($collection->limit < 1 || $collection->page * $collection->limit >= $collection->total) {
      return null;
    }

    $next = $collection->page + 1;

    if ($request->attributes->has('page')) {
      $path = substr($request->getPathInfo(), 0, -strlen((string) $collection->page)) . $next;

      $query = http_build_query($request->query->all());

      if ($query === '') {
        return $path;
      }

      return "{$path}?{$query}";
    }

    $query = http_build_query([...$request->query->all(), 'page' => $next]);

    return "{$request->getPathInfo()}?{$query}";
  }

  private static function cursor(Request $request, ?string $cursor): ?string {
    if ($cursor === null) {
      return null;
    }

    $query = http_build_query([...$request->query->all(), 'cursor' => $cursor]);

    return "{$request->getPathInfo()}?{$query}";
  }
}
