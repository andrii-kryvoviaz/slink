<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use Slink\Shared\Application\Http\Item;
use Symfony\Component\HttpFoundation\Response;

final class ContentResponse extends Response {
  private const string SVG_POLICY = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox";

  public static function file(Item $content, int $status = self::HTTP_OK): self {
    if (!is_string($content->resource)) {
      throw new \InvalidArgumentException('Resource must be a string');
    }

    $response = new self($content->resource, $status, ['Content-Type' => $content->type]);
    $response->setCache($content->cachePolicy->toPayload());

    if (str_starts_with($content->type, 'image/svg')) {
      $response->headers->set('Content-Security-Policy', self::SVG_POLICY);
    }

    return $response;
  }
}
