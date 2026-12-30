<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\HmacUrlSignature;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

final class SignedLinkTest extends HttpTestCase {
  use ImageFormatFixtures;

  private const string SECRET = 'signed-link-test-secret';
  private const string IMAGE = '3f0c1f9e-5b1a-4c57-9d35-0a6f2b7c8d91';
  private const array URLS = ['/api/media/', '/api/image/'];
  private const array TARGETS = ['/media/', '/image/', '/api/image/'];
  private const array LINKS = [
    'original' => '.png',
    'width' => '.png?width=30&s=55a3f6927d0eecb2fdc499e74462c440b1adbddcb470fa605c91ddc99739d40a',
    'height' => '.png?height=20&s=e7021efb4c6fc81460db82861115ed82ec2d02625313dc83e4d889a57f197f02',
    'width and height' => '.png?width=30&height=20&s=2a9d561a71677ae6e5cbd01fa568ef7d833513dc6aba9707856bf791d3a6cc1b',
    'width, height and crop' => '.png?width=30&height=20&crop=1&s=c30504abba5d5b347a9c1ff6af0979460833022b14de721e8abf36d513c2ecb2',
    'crop alone' => '.png?crop=1&s=75cc3760f526f37a37ae2935197ad3172c5aa419c296fed570e182b7aff935fd',
    'width in another format' => '.webp?width=30&s=55a3f6927d0eecb2fdc499e74462c440b1adbddcb470fa605c91ddc99739d40a',
    'other format' => '.webp',
    'jpg format' => '.jpg',
    'everything' => '.webp?width=30&height=20&crop=1&filter=cool&s=9808c3cb545992cf5334620cd247b5bb0b37995e4137386e53ab140e76532283',
    'filter dramatic' => '.png?filter=dramatic&s=777fb1c18eef5c7c327c4a17100c31c0095e7a92575692d60687a2eb1352f2ce',
    'filter noir' => '.png?filter=noir&s=d1aae9c6774802fb53a671861d0672290ba43b50a0430950baa032e126b4cbe1',
    'filter sepia' => '.png?filter=sepia&s=2cd69805611a674f09785774ccc6fef1b5ca29bc6b4e18bd2aee310eb427a75d',
    'filter warm' => '.png?filter=warm&s=b62f1d9d0b0ce9c125c636213a5c78ce1893c82ff0f75eb0c8d4431411aef841',
    'filter cool' => '.png?filter=cool&s=d40e4b1c000c1124be9785c4afc0126c76ef5f65d1832bd34c6b0eb99586287e',
    'filter vivid' => '.png?filter=vivid&s=e5473488362b5e58ab546bd650a80ea3dae8021c4c8780c09519a2d4a5e40fdc',
    'filter fade' => '.png?filter=fade&s=22df65e28c5c64a7a393a4f22b5638aabf2aff635157e12d940e3ae25c193ce6',
  ];

  private string $token = '';
  private string $share = '';

  protected function setUp(): void {
    parent::setUp();

    static::getContainer()->set(HmacUrlSignature::class, new HmacUrlSignature(self::SECRET));
    $ownerId = $this->createUser('signed-link-owner@local.test', 'signedlinkowner', self::PASSWORD);
    $this->token = $this->login('signedlinkowner', self::PASSWORD);
    $bytes = $this->imageBytes('png', 60, 40);

    /** @var StorageInterface $storage */
    $storage = static::getContainer()->get(StorageInterface::class);
    $storage->files()->write(Key::parse(self::IMAGE . '.png'), $bytes);

    /** @var MediaStoreRepositoryInterface $media */
    $media = static::getContainer()->get(MediaStoreRepositoryInterface::class);
    $media->store(Media::create(
      ID::fromString(self::IMAGE),
      ID::fromString($ownerId),
      MediaAttributes::create(self::IMAGE . '.png', ''),
      new MediaMetadata(\strlen($bytes), 'image/png', new Image(new Dimensions(60, 40)), \sha1($bytes)),
    ));
    $media->flush();
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function links(): iterable {
    foreach (self::LINKS as $name => $link) {
      yield $name => [$link];
    }
  }

  #[Test]
  #[DataProvider('links')]
  public function aNewShareIsStoredUnderTheAddressTheOldReleaseWrote(string $link): void {
    $this->publish($link);

    self::assertSame('/media/' . self::IMAGE . $link, $this->database()->fetchOne('SELECT target_url FROM share WHERE uuid = ?', [$this->share]));
  }

  #[Test]
  #[DataProvider('links')]
  public function aLinkOfTheOldReleaseOpensUnderEveryAddressItWasStoredWith(string $link): void {
    $this->publish($link);
    [$extension, $query] = self::parts($link);

    foreach (self::TARGETS as $target) {
      $this->store($target . self::IMAGE . $link);

      $this->assertAnswers(200, $link);
      $this->assertAnswers(200, self::link($extension, \array_reverse($query)));
    }

    $this->unpublishShare($this->token, $this->share);
    $this->assertAnswers(404, $link);
  }

  #[Test]
  #[TestWith(['original', 'image/png', 60, 40])]
  #[TestWith(['width', 'image/png', 30, 20])]
  #[TestWith(['height', 'image/png', 30, 20])]
  #[TestWith(['width and height', 'image/png', 30, 20])]
  #[TestWith(['width, height and crop', 'image/png', 30, 20])]
  #[TestWith(['crop alone', 'image/png', 60, 40])]
  #[TestWith(['width in another format', 'image/webp', 30, 20])]
  #[TestWith(['everything', 'image/webp', 30, 20])]
  #[TestWith(['jpg format', 'image/jpeg', 60, 40])]
  public function aLinkOfTheOldReleaseServesTheVariantItNames(string $name, string $type, int $width, int $height): void {
    $this->publish(self::LINKS[$name]);

    $this->assertAnswers(200, self::LINKS[$name]);
    $response = $this->client->getInternalResponse();
    $served = VipsImage::newFromBuffer($response->getContent());
    self::assertSame([$type, $width, $height], [$response->getHeader('Content-Type'), $served->width, $served->height]);
  }

  #[Test]
  #[DataProvider('links')]
  public function everyChangeOfALinkIsRefused(string $link): void {
    $this->publish($link);
    $this->store('/image/' . self::IMAGE . $link);

    foreach (self::changes(...self::parts($link)) as $change => $changed) {
      $this->assertAnswers(404, $changed, $change);
    }
  }

  #[Test]
  #[TestWith(['.png?width=0&s=e3e1b7c0c8413c1bc0604d26ee60cd5a4385aca00051987077626d5447063f66', 200], 'width of zero')]
  #[TestWith(['.png?width=0&height=20&s=b09ac15419786c7f8d7eac5ecc6e50d51eedd3739fec6f26219b35b6501e29b6', 400], 'width of zero beside a height')]
  #[TestWith(['.png?height=0&s=a93eb688493f7d069aec6a208478c19a6075d3f6a8ae9fc93b216a79c73e7d10', 200], 'height of zero')]
  #[TestWith(['.png?width=-5&s=d877a60ed699bc6a8f5139c27c9be7def4ceefeed32b62f30afe0b5f62b5c24d', 400], 'negative width')]
  #[TestWith(['.png?width=100000&s=975e0c510ad8232284927fdc0fab892882974f203777d974175f6814a6bd152a', 200], 'huge width')]
  #[TestWith(['.png?filter=&s=3e0320aac92617f493d72a46a53ef0a9a69a341dc2f65fff18b925f351d282d0', 404], 'empty filter')]
  #[TestWith(['.png?width=30&filter=blur&s=e50c7c844e58327e2ea17199189e72dc1d25a99d3a5718da309b64f173917b18', 404], 'unknown filter')]
  #[TestWith(['.png?filter=NOIR&s=e09bd29ede39f73dabf845fed1f99a82ab397eb42d9862e3e42c7d20f7b34e34', 404], 'filter in capitals')]
  public function anOddLinkOfTheOldReleaseIsAnsweredAsBefore(string $link, int $status): void {
    $this->publish($link);
    self::assertSame('/media/' . self::IMAGE . $link, $this->database()->fetchOne('SELECT target_url FROM share WHERE uuid = ?', [$this->share]));

    $this->assertAnswers($status, $link);
  }

  /**
   * @param array<string, mixed> $parameters
   */
  #[Test]
  #[TestWith(['width', ['width' => '030'], 200])]
  #[TestWith(['width', ['width' => '+30'], 404])]
  #[TestWith(['width', ['width' => ' 30'], 404])]
  #[TestWith(['width', ['width' => '30.0'], 404])]
  #[TestWith(['width', ['width' => '3e1'], 404])]
  #[TestWith(['width', ['width' => 'abc'], 404])]
  #[TestWith(['width', ['width' => ''], 404])]
  #[TestWith(['width', ['width' => ['30']], 404])]
  #[TestWith(['width', ['height' => ''], 200])]
  #[TestWith(['width', ['height' => '0'], 404])]
  #[TestWith(['width', ['height' => 'false'], 404])]
  #[TestWith(['width', ['height' => 'abc'], 404])]
  #[TestWith(['width', ['crop' => '0'], 200])]
  #[TestWith(['width', ['crop' => 'false'], 200])]
  #[TestWith(['width', ['crop' => 'off'], 200])]
  #[TestWith(['width', ['crop' => 'no'], 200])]
  #[TestWith(['width', ['crop' => ''], 200])]
  #[TestWith(['width', ['crop' => 'maybe'], 404])]
  #[TestWith(['width', ['crop' => '2'], 404])]
  #[TestWith(['width', ['filter' => ''], 404])]
  #[TestWith(['width', ['filter' => 'NOIR'], 404])]
  #[TestWith(['width', ['filter' => 'blur'], 404])]
  #[TestWith(['width', ['other' => '1'], 200])]
  #[TestWith(['width', ['format' => 'webp'], 200])]
  #[TestWith(['width', ['S' => 'x'], 200])]
  #[TestWith(['crop alone', ['crop' => 'true'], 200])]
  #[TestWith(['crop alone', ['crop' => 'TRUE'], 200])]
  #[TestWith(['crop alone', ['crop' => 'on'], 200])]
  #[TestWith(['crop alone', ['crop' => 'yes'], 200])]
  #[TestWith(['crop alone', ['crop' => '01'], 404])]
  #[TestWith(['crop alone', ['crop' => '2'], 404])]
  #[TestWith(['crop alone', ['crop' => '0'], 404])]
  #[TestWith(['crop alone', ['crop' => 'false'], 404])]
  #[TestWith(['crop alone', ['crop' => ''], 404])]
  #[TestWith(['crop alone', ['crop' => ' 1'], 200])]
  #[TestWith(['original', ['width' => ''], 200])]
  #[TestWith(['original', ['width' => '0'], 404])]
  #[TestWith(['original', ['height' => '0'], 404])]
  #[TestWith(['original', ['crop' => '0'], 200])]
  #[TestWith(['original', ['crop' => 'false'], 200])]
  #[TestWith(['original', ['crop' => ''], 200])]
  #[TestWith(['original', ['filter' => ''], 404])]
  #[TestWith(['original', ['s' => 'x'], 200])]
  #[TestWith(['original', ['other' => '1'], 200])]
  #[TestWith(['filter cool', ['filter' => 'COOL'], 404])]
  #[TestWith(['filter cool', ['filter' => ' cool'], 404])]
  #[TestWith(['filter cool', ['filter' => ''], 404])]
  public function aParameterIsReadInTheSpellingsOfTheOldRelease(string $name, array $parameters, int $status): void {
    $this->publish(self::LINKS[$name]);
    [$extension, $query] = self::parts(self::LINKS[$name]);

    $this->assertAnswers($status, self::link($extension, [...$query, ...$parameters]));
  }

  #[Test]
  #[TestWith(['.png?width=30'])]
  #[TestWith(['.png?width=30&s='])]
  #[TestWith(['.png?width=30&s=0'])]
  #[TestWith(['.png?width[]=30'])]
  #[TestWith(['.png?crop=0'])]
  #[TestWith(['.png?'])]
  #[TestWith(['.png?s=55a3f6927d0eecb2fdc499e74462c440b1adbddcb470fa605c91ddc99739d40b'])]
  public function aStoredAddressWithoutAValidSignatureOpensNothing(string $stored): void {
    $this->publish(self::LINKS['original']);
    $this->store('/image/' . self::IMAGE . $stored);

    $this->assertAnswers(404, self::LINKS['original']);
    $this->assertAnswers(404, self::LINKS['width']);
  }

  /**
   * @return array{string, array<string, string>}
   */
  private static function parts(string $link): array {
    [$path, $query] = [...\explode('?', $link), ''];
    \parse_str($query, $parameters);

    /** @var array<string, string> $parameters */
    return [\substr($path, 1), $parameters];
  }

  /**
   * @param array<string, mixed> $query
   */
  private static function link(string $extension, array $query): string {
    if ($query === []) {
      return '.' . $extension;
    }

    return '.' . $extension . '?' . \http_build_query($query);
  }

  /**
   * @param array<string, string> $query
   * @return iterable<string, string>
   */
  private static function changes(string $extension, array $query): iterable {
    $others = ['width' => '31', 'height' => '21', 'crop' => '1', 'filter' => 'sepia'];

    foreach ($others as $name => $value) {
      if (($query[$name] ?? null) === $value) {
        $value = ['crop' => '0', 'filter' => 'noir'][$name] ?? '1';
      }

      yield $name . ' set to ' . $value => self::link($extension, [...$query, $name => $value]);
    }

    foreach (\array_keys($query) as $name) {
      yield 'without ' . $name => self::link($extension, \array_diff_key($query, [$name => true]));
    }

    if (isset($query['s'])) {
      yield 'another signature' => self::link($extension, [...$query, 's' => \strrev($query['s'])]);
      yield 'the plain file' => self::link($extension, []);
    }

    foreach (['png', 'webp', 'jpg'] as $other) {
      if ($other !== $extension) {
        yield 'as ' . $other => self::link($other, $query);
      }
    }
  }

  private function publish(string $link): void {
    [$extension, $query] = self::parts($link);
    unset($query['s']);

    if ($extension !== 'png') {
      $query['format'] = $extension;
    }

    $this->database();
    $status = $this->apiRequest('POST', \sprintf('/api/media/%s/shares?%s', self::IMAGE, \http_build_query($query)), $this->token);
    self::assertSame(201, $status, (string) $this->client->getResponse()->getContent());
    $this->share = $this->extractId((string) $this->client->getResponse()->getContent());
    $this->publishShare($this->token, $this->share);
  }

  private function store(string $target): void {
    $this->database()->executeStatement('UPDATE share SET target_url = ? WHERE uuid = ?', [$target, $this->share]);
  }

  private function assertAnswers(int $status, string $link, string $message = ''): void {
    foreach (self::URLS as $url) {
      $this->database();
      self::assertSame($status, $this->apiRequest('GET', $url . self::IMAGE . $link), $message . ' ' . $url . $link);
    }
  }

  private function database(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager->getConnection();
  }
}
