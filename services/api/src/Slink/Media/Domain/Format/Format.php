<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use BackedEnum;
use Slink\Resource\Domain\Enum\ResourceType;

interface Format extends BackedEnum {
  public static function ofMime(?string $mimeType): ?static;

  /**
   * @return list<static>
   */
  public static function allowedBy(AllowedFormats $setting): array;

  public function type(): ResourceType;

  public function label(): string;

  /**
   * @return list<string>
   */
  public function mimeTypes(): array;

  /**
   * @param class-string<Ability> $ability
   */
  public function is(string $ability): bool;
}
