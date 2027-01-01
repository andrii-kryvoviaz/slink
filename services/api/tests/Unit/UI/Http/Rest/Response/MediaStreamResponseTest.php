<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Enum\ViewCount;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use UI\Http\Rest\Response\MediaStreamResponse;

final class MediaStreamResponseTest extends TestCase {
  /**
   * @return iterable<string, array{string, ?string, int}>
   */
  public static function requests(): iterable {
    yield 'full body' => ['GET', null, 200];
    yield 'partial body' => ['GET', 'bytes=100-199', 206];
    yield 'unsatisfiable range' => ['GET', 'bytes=5000-', 416];
    yield 'head' => ['HEAD', null, 200];
  }

  #[Test]
  #[DataProvider('requests')]
  public function itClosesTheStreamOnceTheResponseIsSent(string $method, ?string $range, int $status): void {
    $stream = FileStream::fromString(\str_repeat('x', 1000));
    $resource = $stream->resource();
    $request = self::request($method, $range);

    $response = MediaStreamResponse::fromItem(Item::fromStream($stream, 'image/png'), $request)->prepare($request);
    self::assertSame($status, $response->getStatusCode());

    \ob_start();
    $response->sendContent();
    \ob_end_clean();

    self::assertFalse(\is_resource($resource));
  }

  #[Test]
  #[DataProvider('contentPolicies')]
  public function onlySvgCarriesTheContentSecurityPolicy(string $method, string $type, ?string $policy): void {
    $response = MediaStreamResponse::fromItem(Item::fromStream(FileStream::fromString('<svg/>'), $type), self::request($method, null));

    self::assertSame($policy, $response->headers->get('Content-Security-Policy'));
  }

  /**
   * @return iterable<string, array{string, string, ?string}>
   */
  public static function contentPolicies(): iterable {
    $policy = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox";

    yield 'svg' => ['GET', 'image/svg+xml', $policy];
    yield 'svg head' => ['HEAD', 'image/svg+xml', $policy];
    yield 'png' => ['GET', 'image/png', null];
  }

  #[Test]
  public function itKeepsTheTimeLimitOfTheWorkerThatSendsIt(): void {
    $limit = (string) \ini_get('max_execution_time');
    \set_time_limit(300);

    try {
      \ob_start();
      MediaStreamResponse::fromItem(Item::fromStream(FileStream::fromString('content'), 'image/png'), self::request('GET', null))->sendContent();
      \ob_end_clean();

      self::assertSame('300', \ini_get('max_execution_time'));
    } finally {
      \set_time_limit((int) $limit);
    }
  }

  /**
   * @return iterable<string, array{CachePolicy}>
   */
  public static function policies(): iterable {
    yield 'revocable' => [CachePolicy::revocable()];
    yield 'private immutable' => [CachePolicy::privateImmutable()];
    yield 'public immutable' => [CachePolicy::publicImmutable()];
  }

  #[Test]
  #[DataProvider('policies')]
  public function itAppliesTheCachePolicyToFullAndPartialBodies(CachePolicy $policy): void {
    $expected = new Response()->setCache($policy->toPayload())->headers->get('Cache-Control');

    foreach ([null, 'bytes=0-9'] as $range) {
      $response = MediaStreamResponse::fromItem(
        Item::fromStream(FileStream::fromString(\str_repeat('x', 1000)), 'image/png', $policy),
        self::request('GET', $range),
      );

      self::assertSame($expected, $response->headers->get('Cache-Control'));
    }
  }

  #[Test]
  public function itDoesNotLetAnUnsatisfiableRangeBeCached(): void {
    $response = MediaStreamResponse::fromItem(
      Item::fromStream(FileStream::fromString('content'), 'image/png', CachePolicy::publicImmutable()),
      self::request('GET', 'bytes=5000-'),
    );

    self::assertSame('no-cache, private', $response->headers->get('Cache-Control'));
  }

  /**
   * @return iterable<string, array{ViewCount, ?string, bool}>
   */
  public static function views(): iterable {
    yield 'counted, whole' => [ViewCount::Counted, null, true];
    yield 'counted, from the start' => [ViewCount::Counted, 'bytes=0-99', true];
    yield 'counted, later part' => [ViewCount::Counted, 'bytes=100-199', false];
    yield 'skipped, whole' => [ViewCount::Skipped, null, false];
    yield 'skipped, from the start' => [ViewCount::Skipped, 'bytes=0-99', false];
  }

  #[Test]
  #[Group('sc-1026')]
  #[DataProvider('views')]
  public function itCountsAViewOnlyForContentThatCounts(ViewCount $views, ?string $range, bool $counts): void {
    $response = MediaStreamResponse::fromItem(
      Item::fromStream(FileStream::fromString(\str_repeat('x', 1000)), 'image/webp', views: $views),
      self::request('GET', $range),
    );

    self::assertSame($counts, $response->countsAsView());
  }

  #[Test]
  public function itRejectsAnItemWithoutAStream(): void {
    $this->expectException(\InvalidArgumentException::class);

    MediaStreamResponse::fromItem(Item::fromContent('content', 'image/png'), self::request('GET', null));
  }

  /**
   * @return iterable<string, array{array<string, string>, ?string}>
   */
  public static function servers(): iterable {
    yield 'web server that sends files' => [['SLINK_SENDFILE' => '1'], '/' . \basename(__FILE__)];
    yield 'no web server' => [[], null];
    yield 'header of a visitor' => [['HTTP_SLINK_SENDFILE' => '1'], null];
  }

  /**
   * @param array<string, string> $server
   */
  #[Test]
  #[DataProvider('servers')]
  public function itLeavesALocalFileToAWebServerThatCanSendIt(array $server, ?string $redirect): void {
    $resource = \fopen(__FILE__, 'rb');
    self::assertNotFalse($resource);
    $stream = new FileStream($resource, (int) \filesize(__FILE__), path: __FILE__);
    $request = Request::create('/', server: $server);
    $request->headers->set('Range', 'bytes=0-9');

    $response = MediaStreamResponse::fromItem(Item::fromStream($stream, 'image/png'), $request)->prepare($request);

    \ob_start();
    $response->sendContent();
    $body = (string) \ob_get_clean();

    self::assertSame($redirect, $response->headers->get('X-Accel-Redirect'));
    self::assertSame($redirect === null ? '<?php' : '', \substr($body, 0, 5));
  }

  private static function request(string $method, ?string $range): Request {
    $request = Request::create('/', $method);

    if ($range !== null) {
      $request->headers->set('Range', $range);
    }

    return $request;
  }
}
