<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Media\Application\Service\Upload\UploadContext;

final class StageProbe {
  /** @var list<string> */
  public static array $ran = [];

  public function __construct(
    private readonly string $name,
    private readonly string $type,
  ) {}

  public function appliesTo(UploadContext $context): bool {
    return $context->type()->value === $this->type;
  }

  public function process(object $context): object {
    self::$ran[] = $this->name;

    return $context;
  }
}
