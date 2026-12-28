<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use Doctrine\ORM\EntityManagerInterface;
use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\HttpTestKernel;
use Tests\Integration\Http\PosterKernel;
use Tests\Integration\Http\SwitchesKernels;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1228')]
final class MediaDescriptionTest extends HttpTestCase {
  use ImageFormatFixtures;
  use SwitchesKernels;

  private string $token = '';

  #[\Override]
  protected function setUp(): void {
    static::$class = HttpTestKernel::class;

    parent::setUp();

    $this->createUser('described-owner@local.test', 'describedowner', self::PASSWORD);
    $this->token = $this->login('describedowner', self::PASSWORD);
  }

  #[Test]
  public function theDetailMergesWhateverTheMediaSaysAboutItself(): void {
    $id = $this->uploadImage($this->token, false);
    $this->useKernel(PosterKernel::class);

    $detail = $this->detail($id);

    self::assertSame($id, $detail['id'] ?? null);
    self::assertSame(12, $detail['duration'] ?? null);
    self::assertArrayNotHasKey('supportsResize', $detail);
    self::assertArrayNotHasKey('supportsFormatConversion', $detail);
    self::assertArrayNotHasKey('isAnimated', $detail);
  }

  #[Test]
  public function theCollectionCoverDrawsThePreviewFileOfTheMedia(): void {
    $id = $this->upload('png', $this->filled(255, 0, 0));
    $collectionId = $this->createCollection($this->token);
    $this->addImageToCollection($this->token, $collectionId, $id);
    $fileName = $this->fileName($id);
    $this->useKernel(PosterKernel::class);
    /** @var StorageInterface $storage */
    $storage = static::getContainer()->get(StorageInterface::class);
    $storage->images()->write(Key::parse('poster-' . $fileName), $this->filled(0, 255, 0));

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/collections/%s/cover', $collectionId), $this->token));
    $cover = VipsImage::newFromBuffer((string) $this->client->getInternalResponse()->getContent());

    self::assertGreaterThan($cover->extract_band(0)->avg() + 50, $cover->extract_band(1)->avg());
  }

  #[Test]
  public function theSharePreviewIsBuiltFromThePreviewFileOfTheMedia(): void {
    $id = $this->uploadImage($this->token, false);
    $this->publishShare($this->token, $this->createImageShare($this->token, $id));
    $fileName = $this->fileName($id);
    $this->useKernel(PosterKernel::class);

    self::assertSame(200, $this->apiRequest('GET', '/api/shares', $this->token));
    /** @var array{data: list<array{shareable: array{name: string, previewUrl: string}}>} $payload */
    $payload = $this->responsePayload();

    self::assertSame($fileName, $payload['data'][0]['shareable']['name']);
    self::assertStringEndsWith('/poster-' . $fileName, $payload['data'][0]['shareable']['previewUrl']);
  }

  #[Test]
  public function aSharePageLoadsItsPreviewsWithTheSameQueriesForAnyNumberOfShares(): void {
    $this->shareTaggedImage('first');
    $single = $this->previewQueries(1);
    $this->shareTaggedImage('second');
    $this->shareTaggedImage('third');

    self::assertGreaterThan(0, $single);
    self::assertSame($single, $this->previewQueries(3));
  }

  #[Test]
  #[TestWith(['gif', true, true])]
  #[TestWith(['png', false, true])]
  #[TestWith(['svg', false, false])]
  public function theDetailOfAnImageReadsItsFile(string $format, bool $animated, bool $resizable): void {
    $bytes = null;

    if ($animated) {
      $bytes = $this->animatedImageBytes($format);
    }

    $detail = $this->detail($this->upload($format, $bytes ?? $this->imageBytes($format)));

    self::assertSame($animated, $detail['isAnimated'] ?? null);
    self::assertSame($resizable, $detail['supportsResize'] ?? null);
    self::assertSame($resizable, $detail['supportsFormatConversion'] ?? null);
  }

  #[Test]
  #[TestWith(['png', 'image/jxl'])]
  #[TestWith(['bmp', 'image/x-bmp'])]
  public function aStoredFileOfAnUnknownTypeIsServedAsItIs(string $format, string $mimeType): void {
    $id = $this->upload($format, $this->imageBytes($format));
    $path = \sprintf('/api/media/%s.%s', $id, $format);
    self::assertSame(200, $this->apiRequest('GET', $path, $this->token));
    $original = $this->client->getInternalResponse()->getContent();

    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->getConnection()->executeStatement('UPDATE media SET mime_type = ? WHERE uuid = ?', [$mimeType, $id]);
    $entityManager->clear();

    $detail = $this->detail($id);

    self::assertFalse($detail['supportsResize'] ?? null);
    self::assertFalse($detail['supportsFormatConversion'] ?? null);
    self::assertFalse($detail['isAnimated'] ?? null);

    self::assertSame(200, $this->apiRequest('GET', $path, $this->token));
    self::assertSame($original, $this->client->getInternalResponse()->getContent());
    self::assertSame($mimeType, $this->client->getResponse()->headers->get('Content-Type'));
  }

  private function filled(int $red, int $green, int $blue): string {
    return VipsImage::black(64, 64, ['bands' => 3])->add([$red, $green, $blue])->cast('uchar')->writeToBuffer('.png');
  }

  private function upload(string $format, string $bytes): string {
    $this->client->request(
      'POST',
      '/api/media',
      [],
      ['image' => $this->uploadedImage($format, $bytes)],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token],
    );

    $response = $this->client->getResponse();
    self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

    return $this->extractId((string) $response->getContent());
  }

  /**
   * @return array<string, mixed>
   */
  private function detail(string $id): array {
    self::assertSame(
      200,
      $this->apiRequest('GET', '/api/media/' . $id, $this->token),
      (string) $this->client->getResponse()->getContent(),
    );

    return $this->responsePayload();
  }

  private function fileName(string $id): string {
    $media = $this->detail($id)['media'] ?? null;
    self::assertIsArray($media);
    self::assertIsString($media['fileName'] ?? null);

    return $media['fileName'];
  }

  private function shareTaggedImage(string $tag): void {
    $id = $this->uploadImage($this->token, false);
    self::assertSame(201, $this->sendJson('POST', '/api/tags', $this->token, ['name' => $tag]));
    $tagId = $this->extractId((string) $this->client->getResponse()->getContent());
    $this->apiRequest('POST', \sprintf('/api/media/%s/tags/%s', $id, $tagId), $this->token);
    $this->publishShare($this->token, $this->createImageShare($this->token, $id));
  }

  private function previewQueries(int $shares): int {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $entityManager->clear();
    $holder->reset();

    self::assertSame(200, $this->apiRequest('GET', '/api/shares', $this->token));
    $listed = $this->responsePayload()['data'] ?? null;
    self::assertIsArray($listed);
    self::assertCount($shares, $listed);

    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];

    return \count(\array_filter(
      $queries,
      static fn(array $query): bool => \preg_match('/(FROM|JOIN) "?(media|resource|resource_tag|tag|short_url)"? /', $query['sql']) === 1,
    ));
  }
}
