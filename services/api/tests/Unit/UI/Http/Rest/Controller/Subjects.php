<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

/**
 * @phpstan-require-extends TestCase
 */
trait Subjects {
  /**
   * @template Subject of HasResource
   * @param class-string<Subject> $capability
   * @return Subject&Stub
   */
  private function subject(string $capability, string $id): HasResource&Stub {
    $subject = $this->createStub($capability);
    $subject->method('resource')->willReturn(
      Resource::create(ID::fromString($id), ResourceType::Image, null, DateTime::now()),
    );

    return $subject;
  }
}
