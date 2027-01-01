<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Upload;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Infrastructure\ChunkedUpload\UploadToken;
use Slink\Media\Infrastructure\ChunkedUpload\UploadTokenCodec;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\ValueObject\Size;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\Clock\ClockInterface;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1227')]
final class ChunkedUploadTest extends HttpTestCase {
  private string $authToken = '';

  private function chunkSize(): int {
    /** @var ConfigurationProviderInterface<object> $provider */
    $provider = static::getContainer()->get(ConfigurationProviderInterface::class);

    return \max(1, Size::parse((string) $provider->get('media.chunkSize'))->bytes);
  }

  /**
   * @return array<int, string>
   */
  private function splitIntoChunks(string $bytes, int $chunkSize): array {
    $chunks = \str_split($bytes, \max(1, $chunkSize));

    return $chunks === [] ? [''] : $chunks;
  }

  private function pngBytes(int $padding = 0): string {
    $width = 2;
    $height = 2;

    $ihdr = \pack('N', $width)
      . \pack('N', $height)
      . \chr(8)
      . \chr(2)
      . \chr(0)
      . \chr(0)
      . \chr(0);

    $raw = '';
    for ($y = 0; $y < $height; $y++) {
      $raw .= \chr(0);
      for ($x = 0; $x < $width * 3; $x++) {
        $raw .= \chr(\random_int(0, 255));
      }
    }

    $compressed = \gzcompress($raw, 9);
    if ($compressed === false) {
      throw new \RuntimeException('Unable to compress test image data.');
    }

    $textChunk = $padding > 0
      ? $this->pngChunk('tEXt', "Comment\x00" . \str_repeat('A', $padding))
      : '';

    return "\x89PNG\r\n\x1a\n"
      . $this->pngChunk('IHDR', $ihdr)
      . $this->pngChunk('IDAT', $compressed)
      . $textChunk
      . $this->pngChunk('IEND', '');
  }

  private function multiChunkPng(int $chunkSize): string {
    return $this->pngBytes($chunkSize + 256);
  }

  private function pngChunk(string $type, string $data): string {
    return \pack('N', \strlen($data))
      . $type
      . $data
      . \pack('N', \crc32($type . $data));
  }

  /**
   * @param array<string, mixed> $payload
   * @return array{0: int, 1: array<string, mixed>}
   */
  private function init(array $payload): array {
    $this->client->request(
      'POST',
      '/api/upload/chunked',
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->authToken, 'CONTENT_TYPE' => 'application/json'],
      \json_encode($payload, JSON_THROW_ON_ERROR),
    );

    $response = $this->client->getResponse();

    /** @var array{data?: array<string, mixed>} $body */
    $body = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR) ?: [];

    return [$response->getStatusCode(), $body['data'] ?? []];
  }

  private function putChunk(string $uploadId, int $index, string $bytes, ?string $uploadToken, bool $complete = false): int {
    return $this->putChunkResponse($uploadId, $index, $bytes, $uploadToken, $complete)[0];
  }

  /**
   * @return array{0: int, 1: array<string, mixed>}
   */
  private function putChunkResponse(string $uploadId, int $index, string $bytes, ?string $uploadToken, bool $complete = false): array {
    $headers = [
      'CONTENT_TYPE' => 'application/octet-stream',
    ];

    if ($this->authToken !== '') {
      $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->authToken;
    }

    if ($uploadToken !== null) {
      $headers['HTTP_X_UPLOAD_TOKEN'] = $uploadToken;
    }

    if ($complete) {
      $headers['HTTP_X_UPLOAD_COMPLETE'] = 'true';
    }

    $this->client->request(
      'PUT',
      \sprintf('/api/upload/chunked/%s/%d', $uploadId, $index),
      [],
      [],
      $headers,
      $bytes,
    );

    $response = $this->client->getResponse();

    /** @var array{data?: array<string, mixed>} $body */
    $body = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR) ?: [];

    return [$response->getStatusCode(), $body['data'] ?? []];
  }

  private function statusResponse(string $uploadId, string $uploadToken): \Symfony\Component\HttpFoundation\Response {
    $this->client->request(
      'GET',
      \sprintf('/api/upload/chunked/%s', $uploadId),
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->authToken, 'HTTP_X_UPLOAD_TOKEN' => $uploadToken],
    );

    return $this->client->getResponse();
  }

  private function completeAfterPause(ClockInterface $clock, int $seconds): int {
    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    self::assertCount(2, $chunks);

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    self::assertSame(200, $this->putChunk($uploadId, 0, $chunks[0], $token));

    $clock->sleep($seconds);
    $this->authToken = $this->login('owneruser', self::PASSWORD);

    return $this->putChunk($uploadId, 1, $chunks[1], $token, complete: true);
  }

  private function codec(): UploadTokenCodec {
    /** @var UploadTokenCodec $codec */
    $codec = static::getContainer()->get(UploadTokenCodec::class);

    return $codec;
  }

  #[Test]
  public function itRejectsAnonymousInitWithUnauthorizedWhenGuestUploadsDisabled(): void {
    $this->setAccessSettings(['allowGuestUploads' => false]);

    $this->client->request(
      'POST',
      '/api/upload/chunked',
      [],
      [],
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode([
        'fileName' => 'sample.png',
        'totalSize' => 1024,
        'mimeType' => 'image/png',
      ], JSON_THROW_ON_ERROR),
    );

    self::assertSame(401, $this->client->getResponse()->getStatusCode());
  }

  #[Test]
  public function itReturnsTokenAndChunkSizeOnInit(): void {
    $this->authToken = $this->actor('owner');

    [$status, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => 4096,
      'mimeType' => 'image/png',
    ]);

    self::assertSame(201, $status);
    self::assertArrayHasKey('uploadId', $data);
    self::assertArrayHasKey('token', $data);
    self::assertArrayHasKey('chunkSize', $data);
    self::assertIsString($data['token']);
    self::assertGreaterThan(0, $data['chunkSize']);
  }

  #[Test]
  public function itStartsWithoutReadingTheWholeSettingsTable(): void {
    $this->authToken = $this->actor('owner');

    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    [$status] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => 4096,
      'mimeType' => 'image/png',
    ]);

    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];
    $reads = \array_filter(\array_column($queries, 'sql'), static fn (string $sql): bool => \str_contains($sql, 'FROM "settings"'));
    $whole = \array_filter($reads, static fn (string $sql): bool => !\str_contains($sql, 'WHERE'));

    self::assertSame(201, $status);
    self::assertNotSame([], $reads);
    self::assertSame([], $whole);
  }

  #[Test]
  public function itUploadsImageInChunksAndCompletesOnLastChunk(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    self::assertGreaterThanOrEqual(2, \count($chunks));

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    $lastIndex = \count($chunks) - 1;

    foreach ($chunks as $index => $chunk) {
      if ($index < $lastIndex) {
        [$status, $chunkData] = $this->putChunkResponse($uploadId, $index, $chunk, $token);
        self::assertSame(200, $status);
        self::assertSame($index, $chunkData['index']);
      }
    }

    [$status, $completionData] = $this->putChunkResponse($uploadId, $lastIndex, $chunks[$lastIndex], $token, complete: true);
    self::assertSame(201, $status);
    self::assertArrayHasKey('id', $completionData);

    $imageId = (string) $completionData['id'];
    self::assertNotSame('', $imageId);

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $this->authToken));
  }

  #[Test]
  public function itStoresAFileThatTheStartOfTheUploadAccepted(): void {
    $this->authToken = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '3M']);

    $bytes = $this->pngBytes(3_050_000);
    self::assertGreaterThan(3 * 1000 * 1000, \strlen($bytes));
    self::assertLessThan(3 * 1024 * 1024, \strlen($bytes));

    $chunks = $this->splitIntoChunks($bytes, $this->chunkSize());
    self::assertGreaterThanOrEqual(2, \count($chunks));

    [$status, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);
    self::assertSame(201, $status);

    $statuses = [];
    foreach ($chunks as $index => $chunk) {
      $statuses[] = $this->putChunk(
        (string) $data['uploadId'],
        $index,
        $chunk,
        (string) $data['token'],
        complete: $index === \count($chunks) - 1,
      );
    }

    self::assertSame([...\array_fill(0, \count($chunks) - 1, 200), 201], $statuses);
  }

  #[Test]
  public function itStripsMetadataFromAnImageUploadedInChunks(): void {
    $this->authToken = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '15M']);
    $this->saveSettings('image', ['stripExifMetadata' => true]);

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    self::assertGreaterThanOrEqual(2, \count($chunks));

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $completionData = [];
    foreach ($chunks as $index => $chunk) {
      [, $completionData] = $this->putChunkResponse(
        (string) $data['uploadId'],
        $index,
        $chunk,
        (string) $data['token'],
        complete: $index === \count($chunks) - 1,
      );
    }

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/image/%s.png', $completionData['id']), $this->authToken));

    $body = (string) $this->client->getInternalResponse()->getContent();
    self::assertStringStartsWith("\x89PNG", $body);
    self::assertStringNotContainsString('Comment', $body);
    self::assertLessThan($chunkSize, \strlen($body));
  }

  #[Test]
  public function itReturnsSameImageIdOnIdempotentCompletionReplay(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    $lastIndex = \count($chunks) - 1;

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    foreach ($chunks as $index => $chunk) {
      if ($index < $lastIndex) {
        $this->putChunk($uploadId, $index, $chunk, $token);
      }
    }

    [$firstStatus, $firstData] = $this->putChunkResponse($uploadId, $lastIndex, $chunks[$lastIndex], $token, complete: true);
    self::assertSame(201, $firstStatus);
    $imageId = (string) $firstData['id'];

    [$replayStatus, $replayData] = $this->putChunkResponse($uploadId, $lastIndex, $chunks[$lastIndex], $token, complete: true);
    self::assertSame(200, $replayStatus);
    self::assertSame($imageId, $replayData['id']);

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $this->authToken));
  }

  #[Test]
  public function itDoesNotCreateASecondImageWhenCompletionRunsAgain(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    foreach ($chunks as $index => $chunk) {
      self::assertSame(200, $this->putChunk($uploadId, $index, $chunk, $token));
    }

    $decoded = $this->codec()->decode($token, \time());

    /** @var \Slink\Media\Infrastructure\ChunkedUpload\ChunkedUploadCompleter $completer */
    $completer = static::getContainer()->get(\Slink\Media\Infrastructure\ChunkedUpload\ChunkedUploadCompleter::class);

    $first = $completer->complete($decoded);
    $second = $completer->complete($decoded);

    self::assertTrue($first->created);
    self::assertFalse($second->created);
    self::assertSame($first->mediaId, $second->mediaId);
  }

  #[Test]
  public function itReportsCompletedStatusWithImageId(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    $lastIndex = \count($chunks) - 1;

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    foreach ($chunks as $index => $chunk) {
      if ($index < $lastIndex) {
        $this->putChunk($uploadId, $index, $chunk, $token);
      }
    }

    [, $completionData] = $this->putChunkResponse($uploadId, $lastIndex, $chunks[$lastIndex], $token, complete: true);
    $imageId = (string) $completionData['id'];

    $response = $this->statusResponse($uploadId, $token);
    self::assertSame(200, $response->getStatusCode());

    /** @var array{data: array<string, mixed>} $body */
    $body = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    self::assertTrue($body['data']['complete']);
    self::assertSame($imageId, $body['data']['id']);
  }

  #[Test]
  public function itRejectsChunkWithoutToken(): void {
    $this->authToken = $this->actor('owner');

    $bytes = $this->pngBytes();

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    self::assertSame(401, $this->putChunk((string) $data['uploadId'], 0, $bytes, null));
  }

  #[Test]
  public function itRejectsChunkWithTamperedToken(): void {
    $this->authToken = $this->actor('owner');

    $bytes = $this->pngBytes();

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    self::assertSame(401, $this->putChunk((string) $data['uploadId'], 0, $bytes, (string) $data['token'] . 'tampered'));
  }

  /**
   * @return iterable<string, array{string, string, int, int}>
   */
  public static function changedChunkSizes(): iterable {
    yield 'lowered' => ['4M', '1M', 4 * 1024 * 1024, 200];
    yield 'raised' => ['1M', '4M', 1024 * 1024 + 1, 413];
  }

  #[Test]
  #[DataProvider('changedChunkSizes')]
  public function anUploadKeepsTheChunkSizeItStartedWith(string $started, string $changed, int $bytes, int $status): void {
    $this->authToken = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '15M', 'chunkSize' => $started]);

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => 5 * 1024 * 1024,
      'mimeType' => 'image/png',
    ]);

    $this->saveSettings('media', ['maxSize' => '15M', 'chunkSize' => $changed]);

    self::assertSame($status, $this->putChunk((string) $data['uploadId'], 0, \str_repeat('a', $bytes), (string) $data['token']));
  }

  #[Test]
  public function itRejectsATokenWithoutAChunkSize(): void {
    $this->authToken = $this->actor('owner');

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => 1024,
      'mimeType' => 'image/png',
    ]);

    /** @var array<string, mixed> $payload */
    $payload = \json_decode((string) \base64_decode(\strtr(\explode('.', (string) $data['token'])[0], '-_', '+/')), true, 512, JSON_THROW_ON_ERROR);
    unset($payload['chunkSize']);
    $old = \json_encode([...$payload, 'isGuest' => false, 'totalChunks' => 1], JSON_THROW_ON_ERROR);
    $secret = static::getContainer()->getParameter('kernel.secret');
    self::assertIsString($secret);
    $token = \implode('.', \array_map(
      static fn (string $part): string => \rtrim(\strtr(\base64_encode($part), '+/', '-_'), '='),
      [$old, \hash_hmac('sha256', $old, $secret, true)],
    ));

    self::assertSame(401, $this->putChunk((string) $data['uploadId'], 0, 'data', $token));
    self::assertSame('Invalid upload token.', $this->responsePayload()['error']['message'] ?? null);
  }

  #[Test]
  public function itReturnsGoneForExpiredToken(): void {
    $this->authToken = $this->actor('owner');

    $expired = $this->codec()->encode(UploadToken::create(
      uploadId: '0b8f3a52-6d41-4c1e-9a77-2f5d1c3e8a01',
      ownerId: 'owner',
      fileName: 'sample.png',
      totalSize: 1024,
      mimeType: 'image/png',
      isPublic: false,
      description: '',
      tagIds: [],
      collectionIds: [],
      chunkSize: 1024,
      expiresAt: \time() - 10,
    ));

    self::assertSame(410, $this->putChunk('0b8f3a52-6d41-4c1e-9a77-2f5d1c3e8a01', 0, 'data', $expired));
  }

  #[Test]
  #[Group('sc-1697')]
  public function itAcceptsAChunkWithinAnHourOfTheUploadStartAndRefusesOneAfter(): void {
    $clock = self::mockTime();
    $this->authToken = $this->actor('owner');

    self::assertSame(201, $this->completeAfterPause($clock, 59 * 60));
    self::assertSame(410, $this->completeAfterPause($clock, 61 * 60));
  }

  #[Test]
  public function itRejectsOwnerMismatch(): void {
    $this->authToken = $this->actor('owner');

    $foreign = $this->codec()->encode(UploadToken::create(
      uploadId: '5c2d7e19-83a4-4f60-b1d2-7a9e4c06f312',
      ownerId: 'someone-else',
      fileName: 'sample.png',
      totalSize: 1024,
      mimeType: 'image/png',
      isPublic: false,
      description: '',
      tagIds: [],
      collectionIds: [],
      chunkSize: 1024,
      expiresAt: \time() + UploadTokenCodec::TTL,
    ));

    self::assertSame(403, $this->putChunk('5c2d7e19-83a4-4f60-b1d2-7a9e4c06f312', 0, 'data', $foreign));
  }

  #[Test]
  public function itRejectsAnonymousRequestWithOwnedToken(): void {
    $this->setAccessSettings(['allowGuestUploads' => true]);

    $owned = $this->codec()->encode(UploadToken::create(
      uploadId: 'a41e9c07-2b58-4d93-8e6f-13c7d5b2a940',
      ownerId: 'owner',
      fileName: 'sample.png',
      totalSize: 1024,
      mimeType: 'image/png',
      isPublic: false,
      description: '',
      tagIds: [],
      collectionIds: [],
      chunkSize: 1024,
      expiresAt: \time() + UploadTokenCodec::TTL,
    ));

    self::assertSame(403, $this->putChunk('a41e9c07-2b58-4d93-8e6f-13c7d5b2a940', 0, 'data', $owned));
  }

  #[Test]
  public function itReportsStatusForResume(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    self::assertGreaterThanOrEqual(2, \count($chunks));

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    $this->putChunk($uploadId, 0, $chunks[0], $token);

    $response = $this->statusResponse($uploadId, $token);
    self::assertSame(200, $response->getStatusCode());

    /** @var array{data: array<string, mixed>} $body */
    $body = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    self::assertSame([0], $body['data']['receivedChunks']);
    self::assertFalse($body['data']['complete']);
    self::assertArrayNotHasKey('id', $body['data']);
  }

  #[Test]
  public function itRejectsCompletionWithMissingChunks(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    self::assertGreaterThanOrEqual(2, \count($chunks));

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    self::assertSame(422, $this->putChunk($uploadId, 0, $chunks[0], $token, complete: true));
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function disallowedBytes(): iterable {
    yield 'unknown format' => ['this is definitely not an image payload', 'text/plain'];
    yield 'format outside the allowed ones' => [
      (string) \base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true),
      'image/gif',
    ];
  }

  #[Test]
  #[DataProvider('disallowedBytes')]
  public function itRejectsADisallowedFormatOnCompletion(string $bytes, string $mimeType): void {
    $this->authToken = $this->actor('owner');
    $this->saveSettings('media', ['maxSize' => '5M', 'allowedFormats' => 'png']);

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    self::assertSame(422, $this->putChunk((string) $data['uploadId'], 0, $bytes, (string) $data['token'], complete: true));

    /** @var array{error: array{violations: list<array{property: string, message: string}>}} $payload */
    $payload = $this->responsePayload();
    self::assertSame(['file'], $this->violatedProperties());
    self::assertStringContainsString(
      \sprintf('The mime type "%s" is not supported.', $mimeType),
      $payload['error']['violations'][0]['message'],
    );
  }

  #[Test]
  public function itRejectsOversizedDeclaredTotalSize(): void {
    $this->authToken = $this->actor('owner');

    [$status] = $this->init([
      'fileName' => 'huge.png',
      'totalSize' => 50 * 1024 * 1024,
      'mimeType' => 'image/png',
    ]);

    self::assertSame(413, $status);
  }

  #[Test]
  public function itRejectsUnsupportedMimeType(): void {
    $this->authToken = $this->actor('owner');

    [$status] = $this->init([
      'fileName' => 'note.txt',
      'totalSize' => 1024,
      'mimeType' => 'text/plain',
    ]);

    self::assertSame(422, $status);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function separatedFileNames(): iterable {
    yield 'nested parent' => ['x/../y.png'];
    yield 'leading parent' => ['../y.png'];
    yield 'backslash' => ['a\\b.png'];
    yield 'slash' => ['a/b.png'];
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function ordinaryFileNames(): iterable {
    yield 'spaces and brackets' => ['IMG 2024 (1).HEIC'];
    yield 'multiple dots' => ['photo.final.png'];
    yield 'unicode' => ['ünïcødé.jpg'];
  }

  #[Test]
  #[DataProvider('separatedFileNames')]
  public function itRejectsFileNamesWithPathSeparators(string $fileName): void {
    $this->authToken = $this->actor('owner');

    [$status] = $this->init([
      'fileName' => $fileName,
      'totalSize' => 1024,
      'mimeType' => 'image/png',
    ]);

    self::assertSame(422, $status);
  }

  #[Test]
  #[DataProvider('ordinaryFileNames')]
  public function itAcceptsOrdinaryFileNames(string $fileName): void {
    $this->authToken = $this->actor('owner');

    [$status] = $this->init([
      'fileName' => $fileName,
      'totalSize' => 1024,
      'mimeType' => 'image/png',
    ]);

    self::assertSame(201, $status);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function methods(): iterable {
    yield 'status' => ['GET'];
    yield 'abort' => ['DELETE'];
  }

  #[Test]
  #[DataProvider('methods')]
  public function itReturnsNotFoundForNonUuidUploadId(string $method): void {
    $this->authToken = $this->actor('owner');

    $this->client->request(
      $method,
      '/api/upload/chunked/not-a-uuid',
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->authToken, 'HTTP_X_UPLOAD_TOKEN' => 'token'],
    );

    self::assertSame(404, $this->client->getResponse()->getStatusCode());
  }

  #[Test]
  public function itReturnsNotFoundForChunkWithNonUuidUploadId(): void {
    $this->authToken = $this->actor('owner');

    $this->client->request(
      'PUT',
      '/api/upload/chunked/not-a-uuid/0',
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->authToken, 'HTTP_X_UPLOAD_TOKEN' => 'token'],
      'aa',
    );

    self::assertSame(404, $this->client->getResponse()->getStatusCode());
  }

  #[Test]
  public function itAbortsUpload(): void {
    $this->authToken = $this->actor('owner');

    $bytes = $this->pngBytes();

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    $this->putChunk($uploadId, 0, \substr($bytes, 0, 4), $token);

    $this->client->request(
      'DELETE',
      \sprintf('/api/upload/chunked/%s', $uploadId),
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->authToken, 'HTTP_X_UPLOAD_TOKEN' => $token],
    );

    self::assertSame(204, $this->client->getResponse()->getStatusCode());

    $this->client->request(
      'GET',
      \sprintf('/api/upload/chunked/%s', $uploadId),
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->authToken, 'HTTP_X_UPLOAD_TOKEN' => $token],
    );

    /** @var array{data: array<string, mixed>} $body */
    $body = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    self::assertSame([], $body['data']['receivedChunks']);
  }

  #[Test]
  public function garbageCollectionReapsCompletedPrefixesAfterTtl(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    $lastIndex = \count($chunks) - 1;

    [, $data] = $this->init([
      'fileName' => 'sample.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $uploadId = (string) $data['uploadId'];
    $token = (string) $data['token'];

    foreach ($chunks as $index => $chunk) {
      if ($index < $lastIndex) {
        $this->putChunk($uploadId, $index, $chunk, $token);
      }
    }

    $this->putChunk($uploadId, $lastIndex, $chunks[$lastIndex], $token, complete: true);

    $chunkStorage = $this->chunkStorage();
    self::assertNotNull($chunkStorage->findCompletedMediaId($uploadId));

    $directory = $this->chunkDir() . '/slink/chunks/' . $uploadId;
    self::assertDirectoryExists($directory);
    \touch($directory, \time() - UploadTokenCodec::TTL - 100000);

    $exitCode = $this->runGarbageCollect();
    self::assertSame(0, $exitCode);

    self::assertNull($chunkStorage->findCompletedMediaId($uploadId));
  }

  #[Test]
  public function garbageCollectionReapsAbandonedUploadsAndKeepsFreshOnes(): void {
    $this->authToken = $this->actor('owner');

    $chunkSize = $this->chunkSize();
    $bytes = $this->multiChunkPng($chunkSize);
    $chunks = $this->splitIntoChunks($bytes, $chunkSize);
    $lastIndex = \count($chunks) - 1;
    self::assertGreaterThanOrEqual(2, \count($chunks));

    [, $abandonedData] = $this->init([
      'fileName' => 'abandoned.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $abandonedUploadId = (string) $abandonedData['uploadId'];
    $abandonedToken = (string) $abandonedData['token'];

    self::assertSame(200, $this->putChunk($abandonedUploadId, 0, $chunks[0], $abandonedToken));

    $abandonedDirectory = $this->chunkDir() . '/slink/chunks/' . $abandonedUploadId;
    self::assertDirectoryExists($abandonedDirectory);
    \touch($abandonedDirectory, \time() - UploadTokenCodec::TTL - 100000);

    [, $freshData] = $this->init([
      'fileName' => 'fresh.png',
      'totalSize' => \strlen($bytes),
      'mimeType' => 'image/png',
    ]);

    $freshUploadId = (string) $freshData['uploadId'];
    $freshToken = (string) $freshData['token'];

    foreach ($chunks as $index => $chunk) {
      if ($index < $lastIndex) {
        self::assertSame(200, $this->putChunk($freshUploadId, $index, $chunk, $freshToken));
      }
    }

    $freshDirectory = $this->chunkDir() . '/slink/chunks/' . $freshUploadId;
    self::assertDirectoryExists($freshDirectory);

    self::assertSame(0, $this->runGarbageCollect());

    self::assertDirectoryDoesNotExist($abandonedDirectory);
    self::assertDirectoryExists($freshDirectory);
    self::assertFileExists($freshDirectory . '/0');

    [$status, $completionData] = $this->putChunkResponse($freshUploadId, $lastIndex, $chunks[$lastIndex], $freshToken, complete: true);
    self::assertSame(201, $status);
    self::assertArrayHasKey('id', $completionData);

    $imageId = (string) $completionData['id'];
    self::assertNotSame('', $imageId);

    self::assertNotNull($this->chunkStorage()->findCompletedMediaId($freshUploadId));
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $this->authToken));
  }

  private function chunkDir(): string {
    /** @var ConfigurationProviderInterface<object> $provider */
    $provider = static::getContainer()->get(ConfigurationProviderInterface::class);

    return (string) $provider->get('storage.adapter.local.dir');
  }

  private function chunkStorage(): \Slink\Media\Infrastructure\ChunkedUpload\Storage\ChunkStorageInterface {
    /** @var \Slink\Media\Infrastructure\ChunkedUpload\Storage\ChunkStorageInterface $storage */
    $storage = static::getContainer()->get(\Slink\Media\Infrastructure\ChunkedUpload\Storage\ChunkStorageInterface::class);

    return $storage;
  }

  private function runGarbageCollect(): int {
    $application = new \Symfony\Bundle\FrameworkBundle\Console\Application($this->client->getKernel());
    $application->setAutoExit(false);

    return $application->run(
      new \Symfony\Component\Console\Input\ArrayInput(['command' => 'image:chunked-upload:gc']),
      new \Symfony\Component\Console\Output\BufferedOutput(),
    );
  }
}
