<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use Symfony\Component\HttpFoundation\Response;

final class SvgPolicy {
  private const string POLICY = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox";

  public static function apply(Response $response, string $type): void {
    if (str_starts_with($type, 'image/svg')) {
      $response->headers->set('Content-Security-Policy', self::POLICY);
    }
  }
}
