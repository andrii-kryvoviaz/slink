<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Settings;

use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Http\HttpTestCase;

final class StorageSettingsTest extends HttpTestCase {
  use ReloadsSettings;

  #[Test]
  public function aDirectoryChangedElsewhereIsUsedByTheNextRequest(): void {
    $before = self::$storage . '/before';
    $after = self::$storage . '/after';
    new Filesystem()->mkdir([$before, $after]);
    $token = $this->actor('owner');
    $this->saveSettings('storage', ['provider' => 'local', 'adapter' => ['local' => ['dir' => $before]]]);

    $this->uploadImage($token, false);
    self::assertCount(1, $this->stored($before));

    $elsewhere = DriverManager::getConnection($this->entityManager()->getConnection()->getParams());
    $elsewhere->update('settings', ['value' => $after], ['"key"' => 'storage.adapter.local.dir']);
    $elsewhere->close();

    $this->uploadImage($token, false);

    self::assertCount(1, $this->stored($before));
    self::assertCount(1, $this->stored($after));
  }

  /**
   * @return list<string>
   */
  private function stored(string $directory): array {
    return \glob($directory . '/slink/images/*') ?: [];
  }
}
