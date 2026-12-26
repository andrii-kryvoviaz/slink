<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Image\Infrastructure\Serializer;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\User\Domain\ValueObject\OAuth\SubjectId;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1215')]
final class ImageNormalizerTest extends HttpTestCase {
  #[Test]
  public function embeddedValuesRespectChangingGroupsAndRetainUngroupedSerialization(): void {
    $metadata = $this->metadata();
    $serializer = $this->serializer();
    $public = ['size' => 1234, 'mimeType' => 'image/png', 'width' => 640, 'height' => 480];
    $ungrouped = ['size' => 1234, 'mime_type' => 'image/png', 'width' => 640, 'height' => 480, 'sha1_hash' => str_repeat('a', 40)];

    self::assertSame($ungrouped, $serializer->normalize($metadata));
    self::assertEquals($public, $serializer->normalize($metadata, context: ['groups' => ['public']]));
    self::assertSame([], $serializer->normalize($metadata, context: ['groups' => ['private']]));
    self::assertEquals($public, $serializer->normalize($metadata, context: ['groups' => 'public']));
    self::assertSame($ungrouped, $serializer->normalize($metadata));
    self::assertSame($ungrouped, $serializer->normalize($metadata, context: ['groups' => []]));
  }

  #[Test]
  public function unrelatedJsonAndExistingScalarAndDateNormalizersStayUnchanged(): void {
    $serializer = $this->serializer();
    $json = new class implements \JsonSerializable {
      public function jsonSerialize(): mixed {
        return ['legacy_name' => 'unchanged'];
      }
    };

    self::assertSame(['legacy_name' => 'unchanged'], $serializer->normalize($json, context: ['groups' => ['public']]));
    self::assertSame('external-subject', $serializer->normalize(SubjectId::fromString('external-subject')));
    self::assertSame(
      ['formattedDate' => '2026-01-15 12:00:00', 'timestamp' => 1768478400],
      $serializer->normalize(DateTime::fromString('2026-01-15T12:00:00+00:00')),
    );
  }

  private function serializer(): NormalizerInterface {
    $serializer = static::getContainer()->get(NormalizerInterface::class);
    self::assertInstanceOf(NormalizerInterface::class, $serializer);

    return $serializer;
  }

  private function metadata(): MediaMetadata {
    return new MediaMetadata(1234, 'image/png', new Image(640, 480), str_repeat('a', 40));
  }
}
