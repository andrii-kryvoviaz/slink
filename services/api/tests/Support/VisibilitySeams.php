<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\MockObject\Stub;
use Slink\Resource\Domain\Service\VisibilityInterface;

trait VisibilitySeams {
  protected function visibilityAnswering(bool $isPublic): VisibilityInterface&Stub {
    $visibility = $this->createStub(VisibilityInterface::class);
    $visibility->method('isPublic')->willReturn($isPublic);

    return $visibility;
  }
}
