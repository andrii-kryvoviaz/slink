<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Assert;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031113024;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031161157;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031202314;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261222215857;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261223220144;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261224134620;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261224153110;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261224162254;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261224165229;

final readonly class Baseline {
  private const array releases = [
    'v1.14.8' => [
      'through' => Version20261128000000::class,
      'without' => [
        Version20261031113024::class,
        Version20261031161157::class,
        Version20261031202314::class,
      ],
    ],
    'v1.14.9' => [
      'through' => Version20261224165229::class,
      'without' => [
        Version20261031113024::class,
        Version20261031161157::class,
        Version20261031202314::class,
        Version20261222215857::class,
        Version20261223220144::class,
        Version20261224134620::class,
        Version20261224153110::class,
        Version20261224162254::class,
      ],
    ],
  ];

  /**
   * @param list<string> $without
   */
  private function __construct(
    public ?string $through,
    public array $without = [],
  ) {}

  public static function empty(): self {
    return new self(null);
  }

  public static function release(string $tag): self {
    if (!\array_key_exists($tag, self::releases)) {
      Assert::fail(\sprintf('No baseline is defined for release %s', $tag));
    }

    $release = self::releases[$tag];

    return new self($release['through'], $release['without']);
  }

  public static function version(string $migration): self {
    return new self($migration);
  }
}
