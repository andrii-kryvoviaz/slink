<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use Icewind\SMB\IFileInfo;
use Icewind\SMB\IShare;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\FileSystem\Smb\Reader;
use Slink\Shared\Infrastructure\FileSystem\Store\SmbStore;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use UI\Http\Rest\Response\MediaStreamResponse;

#[Group('sc-1690')]
final class SmbRangeTest extends TestCase {
  private const int LIMIT = 8_388_608;
  private const int SIZE = self::LIMIT + 4096;
  private const int UPLOADED = 1_700_000_000;

  #[Test]
  public function anOpenRangeOfAShareStopsAtTheLimitUntilTheFileChanges(): void {
    $content = \random_bytes(self::SIZE);
    $range = ['Range' => 'bytes=0-'];

    [$response, $body] = $this->answer($content, self::UPLOADED, $range);
    $etag = (string) $response->headers->get('ETag');

    self::assertSame(206, $response->getStatusCode());
    self::assertSame((string) self::LIMIT, $response->headers->get('Content-Length'));
    self::assertSame(\sprintf('bytes 0-%d/%d', self::LIMIT - 1, self::SIZE), $response->headers->get('Content-Range'));
    self::assertMatchesRegularExpression('/^"[^"]+"$/', $etag);
    self::assertTrue(\substr($content, 0, self::LIMIT) === $body);

    [$response] = $this->answer($content, self::UPLOADED, [...$range, 'If-Range' => $etag]);

    self::assertSame(206, $response->getStatusCode());
    self::assertSame($etag, $response->headers->get('ETag'));

    [$response, $body] = $this->answer($content, self::UPLOADED + 1, [...$range, 'If-Range' => $etag]);

    self::assertSame(200, $response->getStatusCode());
    self::assertNotSame($etag, $response->headers->get('ETag'));
    self::assertTrue($content === $body);
  }

  #[Test]
  public function aLaterPartOfAShareIsReadFromItsOffset(): void {
    $content = \random_bytes(self::SIZE);
    $reader = self::createStub(Reader::class);
    $reader->method('slice')->willReturnCallback(
      static function (string $path, int $offset, int $length) use ($content): mixed {
        $part = self::resource(\str_repeat("\0", $offset) . \substr($content, $offset, $length));
        \fseek($part, $offset);

        return $part;
      },
    );

    [$response, $body] = $this->answer(\str_repeat("\0", self::SIZE), self::UPLOADED, ['Range' => 'bytes=100-'], $reader);

    self::assertSame(206, $response->getStatusCode());
    self::assertSame(\sprintf('bytes 100-%d/%d', self::LIMIT + 99, self::SIZE), $response->headers->get('Content-Range'));
    self::assertTrue(\substr($content, 100, self::LIMIT) === $body);
  }

  /**
   * @return resource
   */
  private static function resource(string $content): mixed {
    $resource = \fopen('php://temp', 'r+b');
    self::assertIsResource($resource);
    \fwrite($resource, $content);
    \rewind($resource);

    return $resource;
  }

  /**
   * @param array<string, string> $headers
   * @return array{Response, string}
   */
  private function answer(string $content, int $modified, array $headers, ?Reader $reader = null): array {
    $info = self::createStub(IFileInfo::class);
    $info->method('getSize')->willReturn(\strlen($content));
    $info->method('getMTime')->willReturn($modified);

    $share = self::createStub(IShare::class);
    $share->method('stat')->willReturn($info);
    $share->method('read')->willReturn(self::resource($content));

    $request = Request::create('/');
    $request->headers->add($headers);

    $stream = new SmbStore($share, 'slink/images', $reader)->stream(Key::parse('original.png'));
    $response = MediaStreamResponse::fromItem(Item::fromStream($stream, 'image/png'), $request)->prepare($request);

    \ob_start();
    $response->sendContent();

    return [$response, (string) \ob_get_clean()];
  }
}
