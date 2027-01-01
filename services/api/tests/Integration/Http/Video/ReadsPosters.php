<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image as VipsImage;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Support\ImageFormatFixtures;

trait ReadsPosters {
  use DrivesFeeds;
  use ImageFormatFixtures;

  protected const array RED = [255, 0, 0];
  protected const array GREEN = [0, 255, 0];
  protected const array BLUE = [0, 0, 255];

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function collectionWith(string ...$ids): string {
    $collectionId = $this->createCollection($this->ownerToken);

    foreach ($ids as $id) {
      $this->added($this->ownerToken, $collectionId, $id);
    }

    return $collectionId;
  }

  private function address(string $route, string $id): string {
    if ($route === 'public') {
      return '/api/media/public/' . $id;
    }

    if ($route === 'collection') {
      $collectionId = $this->collectionWith($id);
      $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

      return \sprintf('/api/media/collection/%s/items/%s', $collectionId, $id);
    }

    return '/api/media/' . $id;
  }

  private function viewer(string $route): string {
    if ($route === 'owner') {
      return $this->ownerToken;
    }

    return $this->nonOwnerToken;
  }

  /**
   * @param array<string, string> $server
   * @return array{int, ResponseHeaderBag, string}
   */
  private function fetch(string $path, ?string $token, array $server = []): array {
    $this->connection();
    $status = $this->apiRequest('GET', $path, $token, $server);

    return [$status, $this->client->getResponse()->headers, $this->client->getInternalResponse()->getContent()];
  }

  private function stored(string $id, string $extension): string {
    $content = $this->stores()->media()->read(Key::parse($id . '.' . $extension));
    self::assertIsString($content);

    return $content;
  }

  private function poster(string $id): VipsImage {
    return VipsImage::newFromBuffer($this->stored($id, 'webp'));
  }

  private function greenImage(int $width = 640): UploadedFile {
    $bytes = VipsImage::black($width, 360, ['bands' => 3])
      ->add(self::GREEN)
      ->cast('uchar')
      ->copy(['interpretation' => 'srgb'])
      ->writeToBuffer('.png');

    return $this->uploadedImage('png', $bytes);
  }

  /**
   * @param list<int> $colour
   */
  private static function coverage(VipsImage $picture, array $colour): float {
    return $picture->extract_band(0, ['n' => 3])->subtract($colour)->abs()->less(80)->bandand()->avg() / 255;
  }
}
