<?php

declare(strict_types=1);

namespace Unit\Slink\Shared\Domain\DataStructures;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\DataStructures\HashMap;

final class HashMapTest extends TestCase {

  #[Test]
  public function itChecksIfKeyExists(): void {
    $hashMap = new HashMap(['existing_key' => 'value']);

    $this->assertTrue($hashMap->has('existing_key'));
    $this->assertFalse($hashMap->has('non_existing_key'));
  }

  #[Test]
  public function itClearsAllValues(): void {
    $hashMap = new HashMap(['key1' => 'value1', 'key2' => 'value2']);

    $hashMap->clear();

    $this->assertEquals(0, $hashMap->count());
    $this->assertEquals([], $hashMap->toArray());
  }

  #[Test]
  public function itCreatesHashMapFromArray(): void {
    $array = ['name' => 'John', 'age' => 30];
    $hashMap = HashMap::fromArray($array);

    $this->assertEquals(2, $hashMap->count());
    $this->assertEquals($array, $hashMap->toArray());
  }

  #[Test]
  public function itRemovesKeys(): void {
    $hashMap = new HashMap(['key1' => 'value1', 'key2' => 'value2']);

    $hashMap->remove('key1');

    $this->assertFalse($hashMap->has('key1'));
    $this->assertTrue($hashMap->has('key2'));
    $this->assertEquals(1, $hashMap->count());
  }

  #[Test]
  public function itReturnsKeys(): void {
    $hashMap = new HashMap(['a' => 1, 'b' => 2, 'c' => 3]);

    $keys = $hashMap->keys();

    $this->assertEquals(['a', 'b', 'c'], $keys);
  }

  #[Test]
  public function itReturnsValues(): void {
    $hashMap = new HashMap(['a' => 1, 'b' => 2, 'c' => 3]);

    $values = $hashMap->values();

    $this->assertEquals([1, 2, 3], $values);
  }

  #[Test]
  public function itSetsAndGetsValues(): void {
    $hashMap = new HashMap();

    $hashMap->set('username', 'john_doe');
    $hashMap->set('email', 'john@example.com');

    $this->assertEquals('john_doe', $hashMap->get('username'));
    $this->assertEquals('john@example.com', $hashMap->get('email'));
  }
}
