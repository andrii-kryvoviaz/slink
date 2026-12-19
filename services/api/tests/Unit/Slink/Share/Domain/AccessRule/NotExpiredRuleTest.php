<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Domain\AccessRule;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Share\Domain\AccessRule\ExpirationAware;
use Slink\Share\Domain\AccessRule\NotExpiredRule;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class NotExpiredRuleTest extends TestCase {
  use ClockSensitiveTrait;

  #[Test]
  public function itAllowsWhenSubjectHasNoExpiration(): void {
    $rule = new NotExpiredRule();
    $subject = $this->subject(null);

    $this->assertTrue($rule->allows($subject));
  }

  #[Test]
  public function itAllowsWhenExpirationIsInTheFuture(): void {
    $rule = new NotExpiredRule();
    $future = DateTime::fromString('2099-12-31T23:59:59+00:00');
    $subject = $this->subject($future);

    $this->assertTrue($rule->allows($subject));
  }

  #[Test]
  public function itThrowsWhenExpirationIsInThePast(): void {
    $rule = new NotExpiredRule();
    $past = DateTime::fromString('2000-01-01T00:00:00+00:00');
    $subject = $this->subject($past);

    $this->expectException(ShareExpiredException::class);

    $rule->allows($subject);
  }

  #[Test]
  public function itThrowsWhenExpirationIsJustBeforeNow(): void {
    self::mockTime(new \DateTimeImmutable('2024-01-01T00:00:00+00:00'));
    $rule = new NotExpiredRule();
    $justBefore = DateTime::fromString('2023-12-31T23:59:59+00:00');
    $subject = $this->subject($justBefore);

    $this->expectException(ShareExpiredException::class);

    $rule->allows($subject);
  }

  #[Test]
  public function itSupportsExpirationAwareSubjects(): void {
    $rule = new NotExpiredRule();

    $this->assertTrue($rule->supports($this->subject(null)));
  }

  #[Test]
  public function itDoesNotSupportOtherSubjects(): void {
    $rule = new NotExpiredRule();

    $this->assertFalse($rule->supports(new \stdClass()));
  }

  private function subject(?DateTime $expiresAt): ExpirationAware {
    return new class($expiresAt) implements ExpirationAware {
      public function __construct(private readonly ?DateTime $expiresAt) {}

      public function getExpiresAt(): ?DateTime {
        return $this->expiresAt;
      }
    };
  }
}
