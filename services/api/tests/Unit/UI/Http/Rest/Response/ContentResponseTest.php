<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Symfony\Component\HttpFoundation\Response;
use UI\Http\Rest\Response\ContentResponse;

final class ContentResponseTest extends TestCase {
  
  /**
   * @throws NotFoundException
   */
  #[Test]
  #[TestWith(['', 'application/json', Response::HTTP_OK])]
  #[TestWith(['binary data', 'image/png', Response::HTTP_PARTIAL_CONTENT])]
  public function fileCarriesContentTypeAndStatus(string $content, string $contentType, int $status): void {
    $response = ContentResponse::file(Item::fromContent($content, $contentType), $status);

    $this->assertSame($status, $response->getStatusCode());
    $this->assertSame($content, $response->getContent());
    $this->assertSame($contentType, $response->headers->get('Content-Type'));
  }

  #[Test]
  public function fileRejectsAResourceThatIsNotAString(): void {
    $this->expectException(\InvalidArgumentException::class);

    ContentResponse::file(Item::fromPayload('type', ['a' => 'b']));
  }
  
  #[Test]
  public function svgResponseCarriesContentSecurityPolicy(): void {
    $response = ContentResponse::file(Item::fromContent('<svg/>', 'image/svg+xml'));

    $this->assertSame(
      "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox",
      $response->headers->get('Content-Security-Policy'),
    );
  }

  #[Test]
  public function rasterResponseCarriesNoContentSecurityPolicy(): void {
    $response = ContentResponse::file(Item::fromContent('bytes', 'image/png'));

    $this->assertFalse($response->headers->has('Content-Security-Policy'));
  }

  #[Test]
  public function publicImmutablePolicyEmitsPublicImmutableLongMaxAge(): void {
    $response = ContentResponse::file(Item::fromContent('bytes', 'image/png', CachePolicy::publicImmutable()));

    $header = $response->headers->get('Cache-Control') ?? '';

    $this->assertStringContainsString('public', $header);
    $this->assertStringContainsString('immutable', $header);
    $this->assertStringContainsString('max-age=31536000', $header);
    $this->assertStringNotContainsString('private', $header);
    $this->assertStringNotContainsString('no-cache', $header);
    $this->assertStringNotContainsString('must-revalidate', $header);
  }

  #[Test]
  public function privateImmutablePolicyEmitsPrivateImmutableLongMaxAge(): void {
    $response = ContentResponse::file(Item::fromContent('bytes', 'image/png', CachePolicy::privateImmutable()));

    $header = $response->headers->get('Cache-Control') ?? '';

    $this->assertStringContainsString('private', $header);
    $this->assertStringContainsString('immutable', $header);
    $this->assertStringContainsString('max-age=31536000', $header);
    $this->assertStringNotContainsString('public', $header);
    $this->assertStringNotContainsString('no-cache', $header);
    $this->assertStringNotContainsString('must-revalidate', $header);
  }

  #[Test]
  public function revocablePolicyEmitsPrivateNoCacheMustRevalidate(): void {
    $response = ContentResponse::file(Item::fromContent('bytes', 'image/png', CachePolicy::revocable()));

    $header = $response->headers->get('Cache-Control') ?? '';

    $this->assertStringContainsString('private', $header);
    $this->assertStringContainsString('no-cache', $header);
    $this->assertStringContainsString('must-revalidate', $header);
    $this->assertStringContainsString('max-age=0', $header);
    $this->assertStringNotContainsString('public', $header);
    $this->assertStringNotContainsString('immutable', $header);
  }

  #[Test]
  public function defaultPolicyIsRevocable(): void {
    $response = ContentResponse::file(Item::fromContent('bytes', 'image/png'));

    $header = $response->headers->get('Cache-Control') ?? '';

    $this->assertStringContainsString('private', $header);
    $this->assertStringContainsString('no-cache', $header);
    $this->assertStringContainsString('must-revalidate', $header);
  }
}