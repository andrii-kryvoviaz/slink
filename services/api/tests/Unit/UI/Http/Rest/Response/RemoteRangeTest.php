<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\FileSystem\Store\S3Store;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use UI\Http\Rest\Response\MediaStreamResponse;

#[Group('sc-1690')]
final class RemoteRangeTest extends TestCase {
  private const int LIMIT = 8_388_608;
  private const int SIZE = self::LIMIT + 4096;
  private const int CAPACITY = 4;

  /**
   * @return iterable<string, array{string, int, int}>
   */
  public static function ranges(): iterable {
    yield 'from the start' => ['bytes=0-', 0, self::LIMIT];
    yield 'from a later byte' => ['bytes=100-', 100, self::LIMIT];
    yield 'closed beyond the limit' => [\sprintf('bytes=0-%d', self::LIMIT), 0, self::LIMIT];
    yield 'suffix beyond the limit' => [\sprintf('bytes=-%d', self::LIMIT + 50), 4046, self::LIMIT];
    yield 'exactly the limit' => [\sprintf('bytes=0-%d', self::LIMIT - 1), 0, self::LIMIT];
    yield 'short' => ['bytes=100-199', 100, 100];
    yield 'short suffix' => ['bytes=-100', self::SIZE - 100, 100];
  }

  #[Test]
  #[DataProvider('ranges')]
  public function aRangeOfARemoteOriginalStopsAtTheLimit(string $range, int $start, int $length): void {
    $content = \random_bytes(self::SIZE);
    [$response, $body] = $this->answer($this->remote($content, '"one"'), ['Range' => $range]);
    $this->assertSlice($content, $start, $length, $response, $body);
    $etag = (string) $response->headers->get('ETag');
    self::assertMatchesRegularExpression('/^"[^"]+"$/', $etag);

    [$response, $body] = $this->answer($this->remote($content, '"one"'), ['Range' => $range, 'If-Range' => $etag]);
    $this->assertSlice($content, $start, $length, $response, $body);
    self::assertSame($etag, $response->headers->get('ETag'));
  }

  #[Test]
  public function aRemoteOriginalIsSentWholeWithoutARangeOrAfterItChanged(): void {
    $before = \random_bytes(self::SIZE);
    $after = \random_bytes(self::SIZE);
    [$response, $body] = $this->answer($this->remote($before, '"one"'));
    $etag = (string) $response->headers->get('ETag');

    self::assertSame(200, $response->getStatusCode());
    self::assertTrue($before === $body);
    self::assertNotSame('', $etag);

    [$response, $body] = $this->answer($this->remote($after, '"two"'), ['Range' => 'bytes=100-', 'If-Range' => $etag]);

    self::assertSame(200, $response->getStatusCode());
    self::assertNotSame($etag, $response->headers->get('ETag'));
    self::assertTrue($after === $body);

    $generated = \random_bytes(self::SIZE);
    [$response, $body] = $this->answer(FileStream::fromString($generated), ['Range' => 'bytes=0-']);

    self::assertSame(206, $response->getStatusCode());
    self::assertFalse($response->headers->has('ETag'));
    self::assertTrue($generated === $body);
  }

  private function assertSlice(string $content, int $start, int $length, Response $response, string $body): void {
    self::assertSame(206, $response->getStatusCode());
    self::assertSame((string) $length, $response->headers->get('Content-Length'));
    self::assertSame(\sprintf('bytes %d-%d/%d', $start, $start + $length - 1, self::SIZE), $response->headers->get('Content-Range'));
    self::assertTrue(\substr($content, $start, $length) === $body);
  }

  /**
   * @param array<string, string> $headers
   * @return array{Response, string}
   */
  private function answer(FileStream $stream, array $headers = []): array {
    $request = Request::create('/');
    $request->headers->add($headers);
    $response = MediaStreamResponse::fromItem(Item::fromStream($stream, 'image/png'), $request)->prepare($request);

    \ob_start();
    $response->sendContent();

    return [$response, (string) \ob_get_clean()];
  }

  private function remote(string $bytes, string $etag): FileStream {
    $respond = static function (CommandInterface $command) use ($bytes, $etag): Result {
      $body = \substr($bytes, (int) \trim((string) $command['Range'], 'bytes=-'));

      return new Result([
        'Body' => Utils::streamFor($body),
        'ContentLength' => \strlen($body),
        'ETag' => $etag,
      ]);
    };
    $client = new S3Client([
      'region' => 'us-east-1',
      'version' => 'latest',
      'credentials' => ['key' => 'access-key', 'secret' => 'secret-key'],
      'handler' => new MockHandler(\array_fill(0, self::CAPACITY, $respond)),
    ]);

    return new S3Store($client, 'my-bucket', '')->stream(Key::parse('original.png'));
  }
}
