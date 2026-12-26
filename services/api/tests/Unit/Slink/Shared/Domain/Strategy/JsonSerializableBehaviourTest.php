<?php

declare(strict_types=1);

namespace Unit\Slink\Shared\Domain\Strategy;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Strategy\JsonSerializableBehaviour;

final class JsonSerializableBehaviourTest extends TestCase {

  #[Test]
  public function itHandlesNullValues(): void {
    $testObject = new TestObjectWithNullValues();

    $result = $testObject->jsonSerialize();

    $expected = [
      'nullable_property' => null,
      'string_property' => 'test'
    ];
    $this->assertEquals($expected, $result);
  }

  #[Test]
  public function itSerializesWithSnakeCaseByDefault(): void {
    $testObject = new TestObjectWithBehaviour();

    $result = $testObject->jsonSerialize();

    $expected = [
      'first_name' => 'John',
      'last_name' => 'Doe',
      'email_address' => 'john.doe@example.com'
    ];
    $this->assertEquals($expected, $result);
  }

  #[Test]
  public function itSkipsUninitializedProperties(): void {
    $testObject = new TestObjectWithUninitializedProperty();

    $result = $testObject->jsonSerialize();

    $expected = ['initialized_property' => 'value'];
    $this->assertEquals($expected, $result);
  }
}

class TestObjectWithBehaviour {
  use JsonSerializableBehaviour;

  private string $emailAddress = 'john.doe@example.com';
  private string $firstName = 'John';
  private string $lastName = 'Doe';

  public function getEmailAddress(): string {
    return $this->emailAddress;
  }

  public function getFirstName(): string {
    return $this->firstName;
  }

  public function getLastName(): string {
    return $this->lastName;
  }

}

class TestObjectWithUninitializedProperty {
  use JsonSerializableBehaviour;

  private string $initializedProperty = 'value';

  public function getInitializedProperty(): string {
    return $this->initializedProperty;
  }
}

class TestObjectWithNullValues {
  use JsonSerializableBehaviour;

  private null $nullableProperty = null;
  private string $stringProperty = 'test';

  public function getNullableProperty(): null {
    return $this->nullableProperty;
  }

  public function getStringProperty(): string {
    return $this->stringProperty;
  }
}
