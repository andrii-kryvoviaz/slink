<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Settings\Infrastructure\Env;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Exception\InvalidAllowedFormatsException;
use Slink\Settings\Infrastructure\Env\MediaProcessor;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;

final class MediaProcessorTest extends TestCase {
  /**
   * @param class-string<\Throwable> $cause
   */
  #[Test]
  #[TestWith(['formats', 'MEDIA_ALLOWED_FORMATS', 'jpge', 'Unknown format "jpge"', InvalidAllowedFormatsException::class])]
  #[TestWith(['size', 'MEDIA_MAX_SIZE', '5T', 'Invalid size: "5T" is not a number with an optional unit k, M or G', InvalidValueObjectException::class])]
  public function aRefusalNamesTheVariableAndKeepsItsCause(string $prefix, string $name, string $value, string $reason, string $cause): void {
    try {
      new MediaProcessor()->getEnv($prefix, $name, static fn (): string => $value);
      self::fail('A bad value must be refused.');
    } catch (RuntimeException $exception) {
      self::assertSame(\sprintf('Invalid environment variable "%s": %s', $name, $reason), $exception->getMessage());
      self::assertInstanceOf($cause, $exception->getPrevious());
    }
  }
}
