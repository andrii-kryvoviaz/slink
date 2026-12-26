<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Tag\Domain\Exception;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Tag\Domain\Exception\DuplicateTagException;

final class DuplicateTagExceptionTest extends TestCase {

  #[Test]
  public function itCreatesExceptionForRootTag(): void {
    $tagName = 'duplicate-root-tag';
    $exception = new DuplicateTagException($tagName);
    
    $expectedMessage = 'Tag "duplicate-root-tag" already exists';
    $this->assertEquals($expectedMessage, $exception->getMessage());
  }

  #[Test]
  public function itCreatesExceptionForChildTag(): void {
    $tagName = 'duplicate-child-tag';
    $parentId = 'parent-123';
    $exception = new DuplicateTagException($tagName, $parentId);
    
    $expectedMessage = 'Tag "duplicate-child-tag" already exists under this parent';
    $this->assertEquals($expectedMessage, $exception->getMessage());
  }
}