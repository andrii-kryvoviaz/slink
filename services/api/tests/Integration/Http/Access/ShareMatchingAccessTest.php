<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Access;

use Doctrine\ORM\EntityManagerInterface;
use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1231')]
final class ShareMatchingAccessTest extends HttpTestCase {
  use ImageFormatFixtures;

  private const array PARAMS = ['width' => 30, 'height' => 20, 'crop' => 1, 'filter' => 'cool'];
  private const array PREFIXES = ['/api/media/', '/api/image/'];

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $imageId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForMediaShares' => false]);
    $this->createUser('matching-owner@local.test', 'matchingowner', self::PASSWORD);
    $this->createUser('matching-non-owner@local.test', 'matchingnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('matchingowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('matchingnonowner', self::PASSWORD);
    $this->imageId = $this->uploadImage($this->ownerToken, false);
  }

  #[Test]
  public function aVariantShareOpensOnBothUrlsWithItsParamsInAnyOrder(): void {
    $this->imageId = $this->uploadSized(60, 40);
    $this->published(self::PARAMS);
    $signed = $this->signed(self::PARAMS);

    foreach ([$signed, \array_reverse($signed)] as $query) {
      $this->assertAnswers(200, $query);

      foreach (self::PREFIXES as $prefix) {
        $path = $this->path($prefix, $query);
        self::assertSame(200, $this->apiRequest('GET', $path));
        $body = $this->client->getInternalResponse()->getContent();
        $served = VipsImage::newFromBuffer($body);
        self::assertSame([30, 20], [$served->width, $served->height]);

        self::assertSame(206, $this->apiRequest('GET', $path, null, ['HTTP_RANGE' => 'bytes=0-9']));
        self::assertSame(\substr($body, 0, 10), $this->client->getInternalResponse()->getContent());
      }
    }
  }

  #[Test]
  public function aVariantShareStoredWithItsParamsInAnotherOrderOpens(): void {
    $share = $this->published(self::PARAMS);
    $signed = $this->signed(self::PARAMS);
    $this->retarget($share, \sprintf('/image/%s.png?%s', $this->imageId, \http_build_query(\array_reverse($signed))));

    $this->assertAnswers(200, $signed);
    $this->assertAnswers(404);
  }

  #[Test]
  public function aShareOpensItsOwnFormatOnly(): void {
    $this->published(['format' => 'webp']);
    $this->published([...self::PARAMS, 'format' => 'webp']);

    $this->assertAnswers(200, extension: 'webp');
    self::assertSame('image/webp', $this->client->getResponse()->headers->get('Content-Type'));
    $this->assertAnswers(200, $this->signed(self::PARAMS), 'webp');

    foreach (['png', 'jpg', 'original'] as $extension) {
      $this->assertAnswers(404, extension: $extension);
      $this->assertAnswers(404, $this->signed(self::PARAMS), $extension);
    }
  }

  #[Test]
  public function anOpenShareLeavesTheLockOfAnotherFormatInPlace(): void {
    $locked = $this->locked($this->published());
    $this->published(['format' => 'webp']);

    $this->assertAnswers(200, extension: 'webp');
    $this->assertAnswers(423);
    self::assertSame($locked, $this->lockedShare($this->path('/api/media/')));
  }

  #[Test]
  public function aPlainShareOpensNoTransform(): void {
    $this->published();

    $this->assertAnswers(200);
    $this->assertAnswers(404, $this->signed(self::PARAMS));
    $this->assertAnswers(404, $this->signed(['width' => 1]));
  }

  #[Test]
  public function aVariantShareOpensNeitherTheOriginalNorAnotherVariant(): void {
    $this->published(self::PARAMS);

    $this->assertAnswers(404);
    $this->assertAnswers(404, extension: 'original');
    $this->assertAnswers(404, ['s' => $this->signed(self::PARAMS)['s']]);
    $this->assertAnswers(404, $this->signed(['width' => 30]));
  }

  #[Test]
  public function aShareStoredWithUnsignedParamsOpensNothing(): void {
    $share = $this->published();
    $this->retarget($share, \sprintf('/image/%s.png?width=30', $this->imageId));

    $this->assertAnswers(404);
    $this->assertAnswers(404, $this->signed(['width' => 30]));
  }

  #[Test]
  public function theSignatureOfAnotherImageOpensNothing(): void {
    $this->published(self::PARAMS);
    $signedForShared = $this->signed(self::PARAMS);
    $this->imageId = $this->uploadImage($this->ownerToken, false);

    $this->assertAnswers(404, $signedForShared);
    $this->assertAnswers(404, $this->signed(self::PARAMS));
  }

  /**
   * @param array<string, int|string> $params
   */
  #[Test]
  #[TestWith([[]])]
  #[TestWith([self::PARAMS])]
  public function anOlderPublishedShareOpensBesideANewerUnpublishedOne(array $params): void {
    [, $newer] = $this->twins($params);
    $this->unpublishShare($this->ownerToken, $newer);

    $this->assertAnswers(200, $this->signed($params));
  }

  #[Test]
  public function anUnpublishedShareAnswersNotFoundWhetherLockedOrExpired(): void {
    $clock = self::mockTime();
    $locked = $this->locked($this->published());
    $this->unpublishShare($this->ownerToken, $locked);
    $expired = $this->published(self::PARAMS);
    $this->setShareExpiration($this->ownerToken, $expired, $this->futureIso(1));
    $this->unpublishShare($this->ownerToken, $expired);
    $clock->sleep(2);

    $this->assertAnswers(404);
    $this->assertAnswers(404, $this->signed(self::PARAMS));
  }

  /**
   * @param array<string, int|string> $params
   */
  #[Test]
  #[TestWith([[]])]
  #[TestWith([self::PARAMS])]
  public function aLockedShareStartsTheUnlockFlow(array $params): void {
    $share = $this->locked($this->published($params));
    $query = $this->signed($params);

    $this->assertAnswers(423, $query);
    self::assertSame($share, $this->lockedShare($this->path('/api/media/', $query)));

    [$status, $cookies] = $this->unlockShare($share, self::SHARE_PASSWORD);
    self::assertContains($status, [200, 204]);

    foreach (self::PREFIXES as $prefix) {
      self::assertSame(200, $this->requestWithCookies('GET', $this->path($prefix, $query), $cookies));
    }
  }

  #[Test]
  public function theNewestLockIsReportedAndEitherPasswordOpensTheFile(): void {
    [$older, $newer] = $this->twins();
    $this->locked($older);
    $this->locked($newer);

    self::assertSame($newer, $this->lockedShare($this->path('/api/media/')));

    foreach ([$older, $newer] as $share) {
      $this->client->getCookieJar()->clear();
      [, $cookies] = $this->unlockShare($share, self::SHARE_PASSWORD);
      self::assertSame(200, $this->requestWithCookies('GET', $this->path('/api/media/'), $cookies));
    }
  }

  /**
   * @param array<string, int|string> $params
   */
  #[Test]
  #[TestWith([[]])]
  #[TestWith([self::PARAMS])]
  public function anExpiredShareAnswersGone(array $params): void {
    $clock = self::mockTime();
    $this->setShareExpiration($this->ownerToken, $this->published($params), $this->futureIso(1));
    $clock->sleep(2);

    $this->assertAnswers(410, $this->signed($params));
  }

  #[Test]
  public function anEditedLinkOfALockedOrExpiredVariantIsNotFound(): void {
    $clock = self::mockTime();
    $this->locked($this->published(['width' => 30]));
    $this->setShareExpiration($this->ownerToken, $this->published(['width' => 40]), $this->futureIso(1));
    $clock->sleep(2);

    foreach ([30, 40] as $width) {
      $this->assertAnswers(404, ['width' => $width]);
      $this->assertAnswers(404, ['width' => $width, 's' => \str_repeat('0', 64)]);
    }
  }

  #[Test]
  public function aPublicImageWithoutAShareOpensOnThePublicRouteOnly(): void {
    $this->imageId = $this->uploadImage($this->ownerToken, true);

    $this->assertAnswers(404);
    $this->assertAnswers(404, $this->signed(self::PARAMS));

    foreach (self::PREFIXES as $prefix) {
      self::assertSame(200, $this->apiRequest('GET', \sprintf('%spublic/%s.png', $prefix, $this->imageId)));
    }
  }

  #[Test]
  public function aShareOfTheCollectionDoesNotOpenTheOriginalOfItsItem(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $this->imageId);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    $this->assertAnswers(404);
    $this->assertAnswers(404, $this->signed(self::PARAMS));
    $this->assertAnswers(404, extension: 'original');
  }

  #[Test]
  public function aGuestIsRefusedAVariantShareWhenMediaSharesRequireSignIn(): void {
    $this->published(self::PARAMS);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForMediaShares' => true]);
    $path = $this->path('/api/media/', $this->signed(self::PARAMS));

    self::assertSame(404, $this->apiRequest('GET', $path));
    self::assertSame(200, $this->apiRequest('GET', $path, $this->nonOwnerToken));
  }

  #[Test]
  public function aRefusedLinkDoesNotTellWhetherTheImageExists(): void {
    $this->published(['width' => 30]);
    $existing = $this->imageId;
    $refused = [[], ['width' => 30], ['width' => 30, 's' => 'forged']];

    foreach ($refused as $query) {
      $this->imageId = $existing;
      $known = $this->answer($query);
      $this->imageId = ID::generate()->toString();

      self::assertSame($this->answer($query), $known);
      self::assertSame(404, $known[0]);
    }
  }

  /**
   * @param array<string, int|string> $params
   */
  #[Test]
  #[TestWith([['width' => 30], '%3Fwidth%3D30'])]
  #[TestWith([['filter' => 'noir'], '%3Ffilter%3Dnoir'])]
  #[TestWith([['width' => 30, 'filter' => 'noir'], '%3Fwidth%3D30%26filter%3Dnoir'])]
  public function paramsEncodedIntoTheExtensionDoNotOpenAVariantShare(array $params, string $suffix): void {
    $this->imageId = $this->uploadSized(60, 40, 'jpeg');
    $this->published($params);
    self::assertSame(200, $this->apiRequest('GET', $this->path('/api/media/', extension: 'jpg'), $this->ownerToken));
    $original = $this->client->getInternalResponse()->getContent();

    foreach (self::PREFIXES as $prefix) {
      foreach ([null, $this->nonOwnerToken] as $token) {
        $status = $this->apiRequest('GET', $this->path($prefix, extension: 'jpg' . $suffix), $token);

        self::assertSame(
          ['status' => 404, 'original' => false],
          ['status' => $status, 'original' => $this->client->getInternalResponse()->getContent() === $original],
          $prefix,
        );
      }
    }

    $this->assertAnswers(404, extension: 'jpg' . $suffix);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function malformedExtensions(): iterable {
    yield 'encoded query' => ['png%3Fwidth%3D30'];
    yield 'encoded query with a signature' => ['png%3Fwidth%3D30%26s%3Dforged'];
    yield 'encoded quality' => ['png%3Fquality%3D100'];
    yield 'encoded array' => ['png%3Fwidth%5B%5D%3D30'];
    yield 'empty encoded query' => ['png%3F'];
    yield 'double encoded query' => ['png%253Fwidth%253D30'];
    yield 'ampersand' => ['png%26width%3D30'];
    yield 'fragment' => ['png%23width'];
    yield 'null byte' => ['png%00'];
    yield 'newline' => ['png%0A'];
    yield 'space' => ['png%20'];
    yield 'second extension' => ['webp.png'];
    yield 'second extension after the shared one' => ['png.webp'];
  }

  #[Test]
  #[DataProvider('malformedExtensions')]
  public function aMalformedExtensionIsNotFoundOnEveryContentRoute(string $extension): void {
    $this->published();
    $this->published(['width' => 30]);
    $this->addToExplore($this->ownerToken, $this->imageId);
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $this->imageId);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    $this->assertAnswers(404, extension: $extension);
    $this->assertAnswers(404, $this->signed(['width' => 30]), $extension);

    foreach (self::PREFIXES as $prefix) {
      $files = [
        $prefix . $this->imageId,
        $prefix . 'public/' . $this->imageId,
        $prefix . 'collection/' . $collectionId . '/items/' . $this->imageId,
      ];

      foreach ($files as $file) {
        self::assertSame(200, $this->apiRequest('GET', $file . '.png', $this->ownerToken), $file);
        self::assertSame(404, $this->apiRequest('GET', $file . '.' . $extension, $this->ownerToken), $file);
        self::assertSame(404, $this->apiRequest('GET', $file . '.' . $extension), $file);
      }
    }
  }

  #[Test]
  #[TestWith(['PNG'])]
  #[TestWith(['original'])]
  #[TestWith(['unknown'])]
  #[TestWith(['jpg'])]
  public function anotherExtensionDoesNotOpenAPlainShare(string $extension): void {
    $this->published();

    $this->assertAnswers(404, extension: $extension);
  }

  #[Test]
  public function qualityOpensNothingThatTheShareDoesNot(): void {
    $this->published(['width' => 30]);

    $this->assertAnswers(404, ['quality' => 100]);
    $this->assertAnswers(404, ['quality' => 100, 's' => $this->signed(['width' => 30])['s']]);
    $this->assertAnswers(200, [...$this->signed(['width' => 30]), 'quality' => 100]);
  }

  #[Test]
  #[TestWith(['width[]=30'])]
  #[TestWith(['filter[]=noir'])]
  #[TestWith(['crop[]=1'])]
  #[TestWith(['width=30&s[]=forged'])]
  public function anArrayParamIsNotFound(string $query): void {
    $this->published();
    $this->published(['width' => 30]);

    foreach (self::PREFIXES as $prefix) {
      self::assertSame(404, $this->apiRequest('GET', $this->path($prefix) . '?' . $query));
    }
  }

  /**
   * @param array<string, int|string> $query
   * @return array{int, string|false}
   */
  private function answer(array $query): array {
    return [$this->apiRequest('GET', $this->path('/api/media/', $query)), $this->client->getResponse()->getContent()];
  }

  /**
   * @param array<string, int|string> $query
   */
  private function assertAnswers(int $status, array $query = [], string $extension = 'png'): void {
    foreach (self::PREFIXES as $prefix) {
      $path = $this->path($prefix, $query, $extension);

      foreach ([null, $this->nonOwnerToken] as $token) {
        self::assertSame($status, $this->apiRequest('HEAD', $path, $token), 'HEAD ' . $path);
        self::assertSame(
          $status === 200 ? 206 : $status,
          $this->apiRequest('GET', $path, $token, ['HTTP_RANGE' => 'bytes=0-9']),
          'Range ' . $path,
        );
        self::assertSame($status, $this->apiRequest('GET', $path, $token), 'GET ' . $path);
      }
    }
  }

  /**
   * @param array<string, int|string> $query
   */
  private function path(string $prefix, array $query = [], string $extension = 'png'): string {
    $path = \sprintf('%s%s.%s', $prefix, $this->imageId, $extension);

    if ($query === []) {
      return $path;
    }

    return $path . '?' . \http_build_query($query);
  }

  /**
   * @param array<string, int|string> $params
   * @return array<string, int|string>
   */
  private function signed(array $params): array {
    if ($params === []) {
      return [];
    }

    /** @var UrlSignatureInterface $signature */
    $signature = static::getContainer()->get(UrlSignatureInterface::class);

    return [...$params, 's' => $signature->sign($this->imageId, $params)];
  }

  /**
   * @param array<string, int|string> $query
   */
  private function published(array $query = []): string {
    $this->database();
    self::assertSame(201, $this->apiRequest(
      'POST',
      \sprintf('/api/media/%s/shares?%s', $this->imageId, \http_build_query($query)),
      $this->ownerToken,
    ));
    $share = $this->extractId((string) $this->client->getResponse()->getContent());
    $this->publishShare($this->ownerToken, $share);

    return $share;
  }

  private function locked(string $share): string {
    $this->setSharePassword($this->ownerToken, $share, self::SHARE_PASSWORD);

    return $share;
  }

  /**
   * @param array<string, int|string> $params
   * @return array{string, string}
   */
  private function twins(array $params = []): array {
    $clock = self::mockTime();
    $older = $this->published($params);
    $clock->sleep(2);
    $newer = $this->published([...$params, 'format' => 'webp']);
    $this->retarget($newer, $this->path('/image/', $this->signed($params)));

    return [$older, $newer];
  }

  private function lockedShare(string $path): mixed {
    self::assertSame(423, $this->apiRequest('GET', $path));

    return $this->responsePayload()['shareId'] ?? null;
  }

  private function retarget(string $share, string $target): void {
    $this->database()->getConnection()->executeStatement('UPDATE share SET target_url = ? WHERE uuid = ?', [$target, $share]);
  }

  private function database(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager;
  }

  private function uploadSized(int $width, int $height, string $format = 'png'): string {
    $this->client->request(
      'POST',
      '/api/media',
      [],
      ['image' => $this->uploadedImage($format, $this->imageBytes($format, $width, $height))],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );
    self::assertSame(201, $this->client->getResponse()->getStatusCode());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }
}
