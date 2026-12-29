<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Infrastructure\Service\PublicUrlBuilder;

final class PublicUrlBuilderTest extends TestCase {
  #[Test]
  public function itBuildsPublicImageUrl(): void {
    $builder = new PublicUrlBuilder();

    $url = $builder->build('image-id', 'image-id.jpg');

    $this->assertSame('/api/media/public/image-id.jpg', $url);
  }

  #[Test]
  public function itPreservesExtensionFromFileName(): void {
    $builder = new PublicUrlBuilder();

    $url = $builder->build('image-id', 'photo.webp');

    $this->assertStringEndsWith('.webp', $url);
  }
}
