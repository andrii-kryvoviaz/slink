<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Context\UserCreationContext;
use Slink\User\Domain\Contracts\OAuthProviderProfile;
use Slink\User\Domain\Enum\ApprovalPolicy;
use Slink\User\Domain\Enum\RegistrationPolicy;
use Slink\User\Domain\Event\OAuth\OAuthAccountWasLinked;
use Slink\User\Domain\Event\UserWasCreated;
use Slink\User\Domain\Factory\OAuthUserFactory;
use Slink\User\Domain\Factory\UserFactory;
use Slink\User\Domain\Service\UsernameGeneratorInterface;
use Slink\User\Domain\Specification\SignUpUsernameSpecification;
use Slink\User\Domain\Specification\UniqueDisplayNameSpecificationInterface;
use Slink\User\Domain\Specification\UniqueEmailSpecificationInterface;
use Slink\User\Domain\Specification\UniqueUsernameSpecificationInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\Credentials;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthSubject;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\TokenClaims;
use Slink\User\Domain\ValueObject\Username;

final class OAuthUserFactoryTest extends TestCase {
  private const string GENERATED_USERNAME = 'andrii.kryvoviaz';

  #[Test]
  public function itCreatesUserWithClaimsData(): void {
    $identity = $this->createIdentity();

    $uniqueUsernameSpec = $this->createStub(UniqueUsernameSpecificationInterface::class);
    $uniqueUsernameSpec->method('isUnique')->willReturn(true);

    $factory = $this->createFactory($this->createRealUserFactory(), $uniqueUsernameSpec);

    $result = $factory->create($identity);

    $this->assertInstanceOf(User::class, $result);
    [$created, $linked] = $result->releaseEvents();
    $this->assertInstanceOf(UserWasCreated::class, $created);
    $this->assertFalse($created->credentials->password->exists());
    $this->assertInstanceOf(OAuthAccountWasLinked::class, $linked);
  }

  #[Test]
  public function itForwardsProviderPoliciesToUserFactory(): void {
    $identity = $this->createIdentity();

    $provider = $this->createStub(OAuthProviderProfile::class);
    $provider->method('getRegistrationPolicy')->willReturn(RegistrationPolicy::Allowed);
    $provider->method('getApprovalPolicy')->willReturn(ApprovalPolicy::Required);

    $userFactory = $this->createMock(UserFactory::class);
    $userFactory->expects($this->once())
      ->method('create')
      ->with(
        $this->isInstanceOf(ID::class),
        $this->isInstanceOf(Credentials::class),
        $identity->getDisplayName(),
        null,
        RegistrationPolicy::Allowed,
        ApprovalPolicy::Required,
      );

    $uniqueUsernameSpec = $this->createStub(UniqueUsernameSpecificationInterface::class);
    $uniqueUsernameSpec->method('isUnique')->willReturn(true);

    $factory = $this->createFactory($userFactory, $uniqueUsernameSpec);

    $factory->create($identity, $provider);
  }

  #[Test]
  public function itDefaultsPoliciesToInheritWhenProviderIsMissing(): void {
    $identity = $this->createIdentity();

    $userFactory = $this->createMock(UserFactory::class);
    $userFactory->expects($this->once())
      ->method('create')
      ->with(
        $this->isInstanceOf(ID::class),
        $this->isInstanceOf(Credentials::class),
        $identity->getDisplayName(),
        null,
        RegistrationPolicy::Inherit,
        ApprovalPolicy::Inherit,
      );

    $uniqueUsernameSpec = $this->createStub(UniqueUsernameSpecificationInterface::class);
    $uniqueUsernameSpec->method('isUnique')->willReturn(true);

    $factory = $this->createFactory($userFactory, $uniqueUsernameSpec);

    $factory->create($identity);
  }

  #[Test]
  #[Group('sc-1129')]
  #[Group('sc-1144')]
  public function itLowercasesPreferredUsername(): void {
    $identity = $this->createIdentityFromClaims([
      'name' => 'Andrii Kryvoviaz',
      'preferred_username' => 'Andy',
    ]);

    $factory = $this->createFactory($this->createRealUserFactory(), $this->usernamesTaken());

    $user = $factory->create($identity);

    $this->assertSame('andy', $user->getUsername()?->toString());
    $this->assertSame('Andrii Kryvoviaz', $user->getDisplayName()->toString());
  }

  #[Test]
  #[Group('sc-1144')]
  public function itTakesPreferredUsernameWithSingleSpecialCharacter(): void {
    $identity = $this->createIdentityFromClaims([
      'name' => 'Andrii Kryvoviaz',
      'preferred_username' => 'john.doe',
    ]);

    $factory = $this->createFactory($this->createRealUserFactory(), $this->usernamesTaken());

    $user = $factory->create($identity);

    $this->assertSame('john.doe', $user->getUsername()?->toString());
  }

  /**
   * @return array<string, array{array<string, mixed>}>
   */
  public static function provideUnusablePreferredUsernames(): array {
    return [
      'claim missing' => [[]],
      'empty' => [['preferred_username' => '']],
      'not a string' => [['preferred_username' => 12345]],
      'email-shaped' => [['preferred_username' => 'user@corp.com']],
      'contains a space' => [['preferred_username' => 'John Doe']],
      'adjacent special characters' => [['preferred_username' => 'john__doe']],
      'reserved name in any casing' => [['preferred_username' => 'Anonymous']],
      'too short' => [['preferred_username' => 'jo']],
      'too long' => [['preferred_username' => str_repeat('a', 31)]],
    ];
  }

  /**
   * @param array<string, mixed> $claims
   */
  #[Test]
  #[Group('sc-1129')]
  #[Group('sc-1144')]
  #[DataProvider('provideUnusablePreferredUsernames')]
  public function itFallsBackToDisplayNameUsernameWhenPreferredUsernameIsUnusable(array $claims): void {
    $identity = $this->createIdentityFromClaims(['name' => 'Andrii Kryvoviaz', ...$claims]);

    $factory = $this->createFactory($this->createRealUserFactory(), $this->usernamesTaken());

    $user = $factory->create($identity);

    $this->assertSame('andrii.kryvoviaz', $user->getUsername()?->toString());
  }

  #[Test]
  #[Group('sc-1144')]
  public function itSuffixesTakenLowercasedPreferredUsername(): void {
    $identity = $this->createIdentityFromClaims([
      'name' => 'Andrii Kryvoviaz',
      'preferred_username' => 'Andy',
    ]);

    $factory = $this->createFactory($this->createRealUserFactory(), $this->usernamesTaken('andy'));

    $user = $factory->create($identity);

    $this->assertSame('andy1', $user->getUsername()?->toString());
  }

  #[Test]
  public function itSuffixesTakenGeneratedUsername(): void {
    $identity = $this->createIdentityFromClaims(['name' => "O'Neil Smith"]);

    $factory = $this->createFactory(
      $this->createRealUserFactory(),
      $this->usernamesTaken('o.neil.smith'),
      $this->generatedUsername('o.neil.smith'),
    );

    $user = $factory->create($identity);

    $this->assertSame('o.neil.smith1', $user->getUsername()?->toString());
  }

  /**
   * @param array<string, mixed> $claims
   */
  #[Test]
  #[TestWith([['name' => 'Anonymous!'], 'anonymous'], 'generated username is reserved')]
  #[TestWith([['name' => '!?!', 'preferred_username' => 'a__b'], null], 'nothing can be generated')]
  public function itFallsBackToDefaultUsernameWhenNoneCanBeGenerated(array $claims, ?string $generated): void {
    $factory = $this->createFactory($this->createRealUserFactory(), $this->usernamesTaken(), $this->generatedUsername($generated));

    $user = $factory->create($this->createIdentityFromClaims($claims));

    $this->assertSame('user', $user->getUsername()?->toString());
  }

  #[Test]
  public function itSuffixesTakenDefaultUsername(): void {
    $identity = $this->createIdentityFromClaims(['name' => '!?!']);

    $factory = $this->createFactory(
      $this->createRealUserFactory(),
      $this->usernamesTaken('user', 'user1'),
      $this->generatedUsername(null),
    );

    $user = $factory->create($identity);

    $this->assertSame('user2', $user->getUsername()?->toString());
  }

  #[Test]
  #[Group('sc-1129')]
  public function itTruncatesTakenMaxLengthPreferredUsernameWhenSuffixing(): void {
    $preferredUsername = str_repeat('b', 30);
    $identity = $this->createIdentityFromClaims([
      'name' => 'Andrii Kryvoviaz',
      'preferred_username' => $preferredUsername,
    ]);

    $factory = $this->createFactory($this->createRealUserFactory(), $this->usernamesTaken($preferredUsername));

    $user = $factory->create($identity);

    $this->assertSame(str_repeat('b', 29) . '1', $user->getUsername()?->toString());
  }

  #[Test]
  public function itKeepsUntakenDisplayNameAsIs(): void {
    $identity = $this->createIdentityFromClaims(['name' => 'Anna Smith']);

    $factory = $this->createFactory(
      $this->createRealUserFactory('Someone Else'),
      $this->usernamesTaken(),
      displayNameSpec: $this->displayNamesTaken('Someone Else'),
    );

    $user = $factory->create($identity);

    $this->assertSame('Anna Smith', $user->getDisplayName()->toString());
  }

  /**
   * @param list<string> $taken
   */
  #[Test]
  #[TestWith([['Anna Smith'], 'Anna Smith 2'])]
  #[TestWith([['Anna Smith', 'Anna Smith 2'], 'Anna Smith 3'])]
  public function itSuffixesTakenDisplayNameWithTheNextFreeNumber(array $taken, string $expected): void {
    $identity = $this->createIdentityFromClaims(['name' => 'Anna Smith']);

    $factory = $this->createFactory(
      $this->createRealUserFactory(...$taken),
      $this->usernamesTaken(),
      displayNameSpec: $this->displayNamesTaken(...$taken),
    );

    $user = $factory->create($identity);

    $this->assertSame($expected, $user->getDisplayName()->toString());
  }

  #[Test]
  public function itTrimsMaxLengthDisplayNameSoTheSuffixFits(): void {
    $name = str_repeat('a', 30);
    $identity = $this->createIdentityFromClaims(['name' => $name]);

    $factory = $this->createFactory(
      $this->createRealUserFactory($name),
      $this->usernamesTaken(),
      displayNameSpec: $this->displayNamesTaken($name),
    );

    $user = $factory->create($identity);

    $this->assertSame(str_repeat('a', 28) . ' 2', $user->getDisplayName()->toString());
  }

  #[Test]
  public function itSuffixesTakenDisplayNameDerivedFromEmailWhenNameClaimIsMissing(): void {
    $identity = $this->createIdentityFromClaims(['email' => 'anna@example.com']);

    $factory = $this->createFactory(
      $this->createRealUserFactory('anna@example.com'),
      $this->usernamesTaken(),
      displayNameSpec: $this->displayNamesTaken('anna@example.com'),
    );

    $user = $factory->create($identity);

    $this->assertSame('anna@example.com 2', $user->getDisplayName()->toString());
  }

  private function createFactory(
    UserFactory $userFactory,
    UniqueUsernameSpecificationInterface $uniqueUsernameSpec,
    ?UsernameGeneratorInterface $usernameGenerator = null,
    ?UniqueDisplayNameSpecificationInterface $displayNameSpec = null,
  ): OAuthUserFactory {
    return new OAuthUserFactory(
      $userFactory,
      $uniqueUsernameSpec,
      new SignUpUsernameSpecification(),
      $usernameGenerator ?? $this->generatedUsername(self::GENERATED_USERNAME),
      $displayNameSpec ?? $this->displayNamesTaken(),
    );
  }

  private function displayNamesTaken(string ...$taken): UniqueDisplayNameSpecificationInterface {
    $uniqueDisplayNameSpec = $this->createStub(UniqueDisplayNameSpecificationInterface::class);
    $uniqueDisplayNameSpec->method('isUnique')
      ->willReturnCallback(fn(DisplayName $displayName): bool => !in_array($displayName->toString(), $taken, true));

    return $uniqueDisplayNameSpec;
  }

  private function generatedUsername(?string $username): UsernameGeneratorInterface {
    $usernameGenerator = $this->createStub(UsernameGeneratorInterface::class);
    $usernameGenerator->method('generate')->willReturn($username === null ? null : Username::fromString($username));

    return $usernameGenerator;
  }

  /**
   * @param array<string, mixed> $claims
   */
  private function createIdentityFromClaims(array $claims): OAuthIdentity {
    return OAuthIdentity::fromTokenClaims(
      TokenClaims::fromPayload([
        'iss' => 'https://id.example.com',
        'sub' => 'subject-1',
        'email' => 'andy@example.com',
        'email_verified' => true,
        ...$claims,
      ]),
      ProviderSlug::fromString('pocket-id'),
    );
  }

  private function usernamesTaken(string ...$taken): UniqueUsernameSpecificationInterface {
    $uniqueUsernameSpec = $this->createStub(UniqueUsernameSpecificationInterface::class);
    $uniqueUsernameSpec->method('isUnique')
      ->willReturnCallback(fn(Username $username): bool => !in_array($username->toString(), $taken, true));

    return $uniqueUsernameSpec;
  }

  private function createIdentity(string $displayName = 'Test User'): OAuthIdentity {
    $identity = $this->createStub(OAuthIdentity::class);
    $identity->method('getEmail')->willReturn(Email::fromString('user@example.com'));
    $identity->method('getDisplayName')->willReturn(DisplayName::fromString($displayName));
    $identity->method('getSubject')->willReturn($this->createStub(OAuthSubject::class));

    return $identity;
  }

  private function createRealUserFactory(string ...$takenDisplayNames): UserFactory {
    $configProvider = $this->createStub(ConfigurationProviderInterface::class);
    $configProvider->method('get')->willReturnCallback(fn(string $key) => match ($key) {
      'user.allowRegistration' => true,
      'user.approvalRequired' => false,
      default => null,
    });

    $uniqueEmailSpec = $this->createStub(UniqueEmailSpecificationInterface::class);
    $uniqueEmailSpec->method('isUnique')->willReturn(true);

    $uniqueUsernameSpec = $this->createStub(UniqueUsernameSpecificationInterface::class);
    $uniqueUsernameSpec->method('isUnique')->willReturn(true);

    $context = new UserCreationContext(
      $uniqueEmailSpec,
      $uniqueUsernameSpec,
      $this->displayNamesTaken(...$takenDisplayNames),
    );

    return new UserFactory($configProvider, $context);
  }
}
