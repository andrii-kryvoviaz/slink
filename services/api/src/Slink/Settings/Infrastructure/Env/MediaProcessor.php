<?php

declare(strict_types=1);

namespace Slink\Settings\Infrastructure\Env;

use Closure;
use Slink\Settings\Domain\ValueObject\Media\MediaSettings;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\Exception\SpecificationException;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;

final readonly class MediaProcessor implements EnvVarProcessorInterface {
  public function getEnv(string $prefix, string $name, Closure $getEnv): string {
    $value = (string) $getEnv($name);

    try {
      return match ($prefix) {
        'formats' => MediaSettings::formats($value)->toString(),
        'videoFormats' => MediaSettings::videoFormats($value)->toString(),
        'maxSize' => MediaSettings::maxSize($value),
        'chunkSize' => MediaSettings::chunkSize($value),
        default => throw new RuntimeException(sprintf('Unsupported env var prefix "%s".', $prefix)),
      };
    } catch (InvalidValueObjectException|SpecificationException $exception) {
      throw new RuntimeException(
        sprintf('Invalid environment variable "%s": %s', $name, $exception->getMessage()),
        previous: $exception,
      );
    }
  }

  /**
   * @return array<string, string>
   */
  public static function getProvidedTypes(): array {
    return ['formats' => 'string', 'videoFormats' => 'string', 'maxSize' => 'string', 'chunkSize' => 'string'];
  }
}
