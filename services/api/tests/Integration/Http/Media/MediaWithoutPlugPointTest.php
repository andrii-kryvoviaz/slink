<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\AnalyzerlessKernel;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\HttpTestKernel;
use Tests\Integration\Http\SwitchesKernels;
use Tests\Integration\Http\TransformerlessKernel;

#[Group('sc-1228')]
final class MediaWithoutPlugPointTest extends HttpTestCase {
  use SwitchesKernels;

  #[\Override]
  protected function setUp(): void {
    static::$class = HttpTestKernel::class;

    parent::setUp();
  }

  #[Test]
  public function anUploadNoAnalyzerSupportsIsRejectedAsAnUnsupportedFormat(): void {
    $this->useKernel(AnalyzerlessKernel::class);
    $token = $this->owner();

    self::assertSame(422, $this->uploadImageWithFields($token, []), (string) $this->client->getResponse()->getContent());

    /** @var array{error: array{violations: list<array{property: string, message: string}>}} $payload */
    $payload = $this->responsePayload();
    self::assertSame('image', $payload['error']['violations'][0]['property']);
    self::assertSame(
      <<<'MESSAGE'
        The mime type "image/png" is not supported.
        <a href="/help/faq#supported-image-formats"
            class="text-indigo-500 hover:text-indigo-700 mt-2 block"
        >See supported formats</a>
        MESSAGE,
      $payload['error']['violations'][0]['message'],
    );

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertSame(0, (int) $entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM "media"'));
  }

  #[Test]
  public function mediaNoTransformerSupportsIsServedUnchanged(): void {
    $this->useKernel(TransformerlessKernel::class);
    $token = $this->owner();
    $file = $this->sampleImage();
    $original = (string) \file_get_contents($file->getPathname());
    $this->client->request('POST', '/api/media', [], ['image' => $file], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    $id = $this->extractId((string) $this->client->getResponse()->getContent());
    self::assertNotSame('', $id, (string) $this->client->getResponse()->getContent());
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s.png', $id), $token));
    $stored = (string) $this->client->getInternalResponse()->getContent();
    self::assertSame(\getimagesizefromstring($original), \getimagesizefromstring($stored));

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s.png?width=1', $id), $token));
    self::assertSame($stored, $this->client->getInternalResponse()->getContent());
  }

  private function owner(): string {
    $this->createUser('plugless-owner@local.test', 'pluglessowner', self::PASSWORD);

    return $this->login('pluglessowner', self::PASSWORD);
  }
}
