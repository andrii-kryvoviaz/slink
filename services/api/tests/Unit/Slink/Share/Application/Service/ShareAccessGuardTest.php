<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Share\Application\Service\ShareAccessGuard;
use Slink\Share\Domain\Service\ShareUnlockVerifierInterface;
use Slink\Share\Domain\AccessRule\ExpirationAware;
use Slink\Share\Domain\AccessRule\NotExpiredRule;
use Slink\Share\Domain\AccessRule\PasswordProtected;
use Slink\Share\Domain\AccessRule\PasswordRule;
use Slink\Share\Domain\AccessRule\PublicationAware;
use Slink\Share\Domain\AccessRule\PublishedRule;
use Slink\Share\Domain\AccessRule\ShareAccessRule;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Share\Domain\ValueObject\HashedSharePassword;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class ShareAccessGuardTest extends TestCase {
  #[Test]
  public function itDeniesWhenAnyRuleDenies(): void {
    $guard = new ShareAccessGuard([
      $this->ruleAllowing(),
      $this->ruleDenying(),
      $this->ruleAllowing(),
    ]);

    $this->assertFalse($guard->allows(new \stdClass()));
  }

  #[Test]
  public function itSkipsRulesThatDoNotSupportSubject(): void {
    $guard = new ShareAccessGuard([
      $this->ruleUnsupportedDenying(),
      $this->ruleAllowing(),
    ]);

    $this->assertTrue($guard->allows(new \stdClass()));
  }

  #[Test]
  public function itAllowsWhenAllRulesAllow(): void {
    $guard = new ShareAccessGuard([
      new PublishedRule(),
      new NotExpiredRule(),
      new PasswordRule($this->context([])),
    ]);

    $subject = $this->subject(true, null, null, 'share-1');

    $this->assertTrue($guard->allows($subject));
  }

  #[Test]
  public function itThrowsShareExpiredWhenNotExpiredRuleFails(): void {
    $guard = new ShareAccessGuard([
      new PublishedRule(),
      new NotExpiredRule(),
      new PasswordRule($this->context([])),
    ]);

    $past = DateTime::fromString('2000-01-01T00:00:00+00:00');
    $subject = $this->subject(true, $past, null, 'share-1');

    $this->expectException(ShareExpiredException::class);

    $guard->allows($subject);
  }

  #[Test]
  public function anOpenDoorAfterALockedOneWinsAndLaterDoorsAreNotAsked(): void {
    $asked = 0;

    $opened = new ShareAccessGuard([])->any([
      $this->lockedDoor('share-1'),
      static fn (): bool => true,
      static function () use (&$asked): bool {
        $asked++;

        return true;
      },
    ]);

    $this->assertTrue($opened);
    $this->assertSame(0, $asked);
  }

  #[Test]
  public function theFirstLockedDoorIsReportedBeforeAnExpiredOneWhateverTheOrder(): void {
    $orders = [
      [$this->expiredDoor(), $this->lockedDoor('share-1'), $this->lockedDoor('share-2')],
      [$this->lockedDoor('share-1'), $this->lockedDoor('share-2'), $this->expiredDoor()],
    ];

    foreach ($orders as $doors) {
      $this->assertSame('share-1', $this->lockedShareOf($doors));
    }
  }

  #[Test]
  public function anExpiredDoorIsReportedWhenNoneIsOpenOrLocked(): void {
    $this->expectException(ShareExpiredException::class);

    new ShareAccessGuard([])->any([$this->closedDoor(), $this->expiredDoor(), $this->closedDoor()]);
  }

  #[Test]
  public function noOpenDoorIsRefused(): void {
    $guard = new ShareAccessGuard([]);

    $this->assertFalse($guard->any([]));
    $this->assertFalse($guard->any([$this->closedDoor(), $this->closedDoor()]));
  }

  /**
   * @param list<\Closure(): bool> $doors
   */
  private function lockedShareOf(array $doors): string {
    try {
      new ShareAccessGuard([])->any($doors);
    } catch (SharePasswordRequiredException $exception) {
      return $exception->getShareId();
    }

    $this->fail('No door asked for its password.');
  }

  /**
   * @return \Closure(): bool
   */
  private function closedDoor(): \Closure {
    return static fn (): bool => false;
  }

  /**
   * @return \Closure(): bool
   */
  private function lockedDoor(string $shareId): \Closure {
    return static fn (): bool => throw new SharePasswordRequiredException($shareId);
  }

  /**
   * @return \Closure(): bool
   */
  private function expiredDoor(): \Closure {
    return static fn (): bool => throw new ShareExpiredException();
  }

  /**
   * @param list<string> $verified
   */
  private function context(array $verified): ShareUnlockVerifierInterface {
    $verifiedIds = \array_map(static fn(string $id): ID => ID::fromString($id), $verified);

    return new class($verifiedIds) implements ShareUnlockVerifierInterface {
      /**
       * @param list<ID> $verified
       */
      public function __construct(private readonly array $verified) {}

      public function isVerified(ID $shareId, ?HashedSharePassword $password): bool {
        foreach ($this->verified as $verified) {
          if ($verified->equals($shareId)) {
            return true;
          }
        }

        return false;
      }
    };
  }

  private function subject(
    bool $isPublished,
    ?DateTime $expiresAt,
    ?HashedSharePassword $password,
    string $id,
  ): object {
    return new class($isPublished, $expiresAt, $password, $id) implements PublicationAware, ExpirationAware, PasswordProtected {
      public function __construct(
        private readonly bool $isPublished,
        private readonly ?DateTime $expiresAt,
        private readonly ?HashedSharePassword $password,
        private readonly string $id,
      ) {}

      public function isPublished(): bool {
        return $this->isPublished;
      }

      public function getExpiresAt(): ?DateTime {
        return $this->expiresAt;
      }

      public function getPassword(): ?HashedSharePassword {
        return $this->password;
      }

      public function getId(): string {
        return $this->id;
      }
    };
  }

  private function ruleAllowing(): ShareAccessRule {
    return new class implements ShareAccessRule {
      public function supports(object $subject): bool {
        return true;
      }

      public function allows(object $subject): bool {
        return true;
      }
    };
  }

  private function ruleDenying(): ShareAccessRule {
    return new class implements ShareAccessRule {
      public function supports(object $subject): bool {
        return true;
      }

      public function allows(object $subject): bool {
        return false;
      }
    };
  }

  private function ruleUnsupportedDenying(): ShareAccessRule {
    return new class implements ShareAccessRule {
      public function supports(object $subject): bool {
        return false;
      }

      public function allows(object $subject): bool {
        return false;
      }
    };
  }
}
