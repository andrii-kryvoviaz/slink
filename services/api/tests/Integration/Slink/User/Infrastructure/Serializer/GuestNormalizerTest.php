<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\User\Infrastructure\Serializer;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Domain\ValueObject\OAuth\SubjectId;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1215')]
final class GuestNormalizerTest extends HttpTestCase {
  #[Test]
  public function aGuestIsNormalizedAsAUser(): void {
    self::assertEquals(
      ['id' => 'guest', 'displayName' => 'Guest', 'username' => 'guest', 'email' => 'guest@localhost'],
      $this->serializer()->normalize(GuestUser::create(), context: ['groups' => ['public']]),
    );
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
}
