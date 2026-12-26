<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\Exception\InvalidPasswordException;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use function password_hash;
use function password_verify;

final class HashedPasswordTest extends TestCase {

  private const VALID_PASSWORD = 'mypassword123';
  private const WRONG_PASSWORD = 'wrongpassword';

  /**
   * @return array<string, array{string, string}>
   */
  public static function provideInvalidPasswords(): array {
    return [
      'Empty password' => ['', 'Min 6 characters password'],
      'Single character' => ['a', 'Min 6 characters password'],
      'Two characters' => ['ab', 'Min 6 characters password'],
      'Three characters' => ['abc', 'Min 6 characters password'],
      'Four characters' => ['abcd', 'Min 6 characters password'],
      'Five characters' => ['abcde', 'Min 6 characters password'],
    ];
  }

  /**
   * @return array<string, array{string}>
   */
  public static function provideValidPasswords(): array {
    return [
      'Minimum length' => ['abcdef'],
      'Alphanumeric' => ['password123'],
      'Mixed case' => ['MyPassword'],
      'With symbols' => ['P@ssw0rd!'],
      'Very long password' => ['very_long_password_that_should_work_fine_123'],
      'Only numbers' => ['123456'],
      'Mixed alphanumeric' => ['AbCdEf123'],
      'With spaces' => ['my password 123'],
      'Unicode characters' => ['пароль123'],
      'Special symbols' => ['test#$%^&*()'],
    ];
  }

  #[Test]
  public function itCreatesFromExistingHash(): void {
    $hash = password_hash('testpassword', PASSWORD_BCRYPT, ['cost' => 12]);
    $hashedPassword = HashedPassword::fromHash($hash);

    $this->assertInstanceOf(HashedPassword::class, $hashedPassword);
    $this->assertSame($hash, $hashedPassword->toString());
  }

  #[Test]
  public function itDoesNotMatchIncorrectPassword(): void {
    $plainPassword = self::VALID_PASSWORD;
    $wrongPassword = self::WRONG_PASSWORD;
    $hashedPassword = HashedPassword::encode($plainPassword);

    $this->assertFalse($hashedPassword->match($wrongPassword));
  }

  #[Test]
  public function itEncodesValidPassword(): void {
    $password = self::VALID_PASSWORD;
    $hashedPassword = HashedPassword::encode($password);

    $this->assertInstanceOf(HashedPassword::class, $hashedPassword);
    $this->assertNotSame($password, $hashedPassword->toString());
    $this->assertTrue(password_verify($password, $hashedPassword->toString()));
    $this->assertStringStartsWith('$2y$', $hashedPassword->toString());
  }

  #[Test]
  #[DataProvider('provideValidPasswords')]
  public function itEncodesValidPasswords(string $validPassword): void {
    $hashedPassword = HashedPassword::encode($validPassword);

    $this->assertInstanceOf(HashedPassword::class, $hashedPassword);
    $this->assertTrue($hashedPassword->match($validPassword));
  }

  #[Test]
  public function itHandlesCaseSensitivePasswords(): void {
    $password = 'MyPassword123';
    $hashedPassword = HashedPassword::encode($password);

    $this->assertTrue($hashedPassword->match('MyPassword123'));
    $this->assertFalse($hashedPassword->match('mypassword123'));
    $this->assertFalse($hashedPassword->match('MYPASSWORD123'));
  }

  #[Test]
  #[TestWith([''])]
  #[TestWith(['!'])]
  #[TestWith(['*0'])]
  #[TestWith([self::VALID_PASSWORD])]
  public function itNeverMatchesWithoutAPassword(string $password): void {
    $this->assertFalse(HashedPassword::none()->match($password));
  }

  #[Test]
  public function itEqualsOnlyTheSameHash(): void {
    $password = HashedPassword::encode(self::VALID_PASSWORD);

    $this->assertTrue($password->equals(HashedPassword::fromHash($password->toString())));
    $this->assertFalse($password->equals(HashedPassword::encode(self::VALID_PASSWORD)));
    $this->assertFalse($password->equals(HashedPassword::none()));
    $this->assertFalse($password->equals(null));
  }

  #[Test]
  public function itExistsUnlessTheStoredValueIsEmpty(): void {
    $this->assertSame('', HashedPassword::none()->toString());
    $this->assertFalse(HashedPassword::none()->exists());
    $this->assertFalse(HashedPassword::fromHash('')->exists());
    $this->assertTrue(HashedPassword::encode(self::VALID_PASSWORD)->exists());
  }

  #[Test]
  #[DataProvider('provideInvalidPasswords')]
  public function itThrowsExceptionForInvalidPassword(string $invalidPassword, string $expectedMessage): void {
    $this->expectException(InvalidPasswordException::class);
    $this->expectExceptionMessage($expectedMessage);

    HashedPassword::encode($invalidPassword);
  }
}
