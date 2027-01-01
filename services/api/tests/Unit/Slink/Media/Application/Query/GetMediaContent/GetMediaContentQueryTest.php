<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Query\GetMediaContent;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Query\GetMediaContent\GetMediaContentQuery;

final class GetMediaContentQueryTest extends TestCase {
  #[Test]
  public function itPreservesSignatureWhenFormatIsApplied(): void {
    $query = new GetMediaContentQuery(s: 'sig')->withParameters(['width' => '100']);

    $formatted = $query->withFormat('webp');

    $this->assertSame('webp', $formatted->getFormat());
    $this->assertSame('sig', $formatted->getTransformSignature());
    $this->assertSame(['width' => '100'], $formatted->getParameters());
  }
}
