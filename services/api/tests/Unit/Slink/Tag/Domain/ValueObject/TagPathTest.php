<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Tag\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Tag\Domain\ValueObject\TagName;
use Slink\Tag\Domain\ValueObject\TagPath;

final class TagPathTest extends TestCase {

  #[Test]
  public function itCreatesRootPath(): void {
    $tagName = TagName::fromString('root-tag');
    $tagPath = TagPath::createRoot($tagName);

    $this->assertEquals('#root-tag', $tagPath->getValue());
    $this->assertEquals('root-tag', $tagPath->getTagName());
  }

  #[Test]
  public function itCreatesChildPath(): void {
    $parentPath = TagPath::fromString('#parent');
    $childName = TagName::fromString('child');
    $childPath = TagPath::createChild($parentPath, $childName);

    $this->assertEquals('#parent/child', $childPath->getValue());
    $this->assertEquals('child', $childPath->getTagName());
  }

  #[Test]
  public function itCreatesDeepChildPath(): void {
    $parentPath = TagPath::fromString('#parent/middle');
    $childName = TagName::fromString('child');
    $childPath = TagPath::createChild($parentPath, $childName);

    $this->assertEquals('#parent/middle/child', $childPath->getValue());
  }

  #[Test]
  public function itExtractsTagNameFromPath(): void {
    $simplePath = TagPath::fromString('#simple-tag');
    $this->assertEquals('simple-tag', $simplePath->getTagName());

    $nestedPath = TagPath::fromString('#parent/child/grandchild');
    $this->assertEquals('grandchild', $nestedPath->getTagName());
  }

  #[Test]
  public function itCreatesFromPayloadWithValue(): void {
    $payload = ['value' => '#payload/path'];
    $path = TagPath::fromPayload($payload);

    $this->assertEquals('#payload/path', $path->getValue());
  }

  #[Test]
  public function itCreatesFromPayloadWithPath(): void {
    $payload = ['path' => '#payload/path/alt'];
    $path = TagPath::fromPayload($payload);

    $this->assertEquals('#payload/path/alt', $path->getValue());
  }

  #[Test]
  public function itConvertsToPayload(): void {
    $path = TagPath::fromString('#test/path');
    $payload = $path->toPayload();

    $this->assertEquals(['value' => '#test/path'], $payload);
  }
}
