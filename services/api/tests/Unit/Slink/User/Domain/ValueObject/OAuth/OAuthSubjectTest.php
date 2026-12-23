<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\ValueObject\OAuth\OAuthSubject;

final class OAuthSubjectTest extends TestCase {

  #[Test]
  public function itFormatsToKey(): void {
    $subject = OAuthSubject::fromPrimitives('google', 'sub-99');

    $this->assertSame('google:sub-99', $subject->toKey());
  }

  #[Test]
  public function itRoundtripsViaFromKey(): void {
    $original = OAuthSubject::fromPrimitives('keycloak', 'abc-def');
    $restored = OAuthSubject::fromKey($original->toKey());

    $this->assertSame($original->toKey(), $restored->toKey());
    $this->assertEquals($original->getProvider(), $restored->getProvider());
    $this->assertSame($original->getSub()->toString(), $restored->getSub()->toString());
  }
}
