<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('sc-2141')]
final class MediaEventsTest extends TestCase {
  private const string EVENTS = 'Slink\\Media\\Domain\\Event\\';
  private const string IMAGE_EVENT = '/Image(WasCreated|WasDeleted|WasTagged|WasUntagged|TagsWereReassigned|AttributesWasUpdated|LicenseWasUpdated|MetadataWasUpdated)/';
  private const string IMAGE_COMMAND = '/\b(Update|AdminUpdate|Tag|Untag|Delete|AdminDelete|BatchDelete|BatchReassign)Images?(Command|Handler|Result)\b/';
  private const string IMAGE_HANDLER = '/function (handle|apply)Image\w*/';
  private const string MEDIA_HANDLER = '/function (?:handle|apply)(Media\w+)\(/';

  #[Test]
  public function noSourceOrTestNamesAnImageEventOrCommand(): void {
    $offenders = [];

    foreach ([...self::files('src'), ...self::files('tests')] as $path => $source) {
      if ($path === __FILE__) {
        continue;
      }

      foreach ([self::IMAGE_EVENT, self::IMAGE_COMMAND] as $pattern) {
        if (\preg_match($pattern, $source . ' ' . \basename($path, '.php'), $match) === 1) {
          $offenders[] = $path . ' names ' . $match[0];
        }
      }
    }

    self::assertSame([], $offenders);
  }

  #[Test]
  public function noHandlerIsStillNamedAfterAnImageEvent(): void {
    $offenders = [];

    foreach (self::files('src') as $path => $source) {
      if (\preg_match_all(self::IMAGE_HANDLER, $source, $matches) > 0) {
        $offenders[] = $path . ': ' . \implode(', ', $matches[0]);
      }
    }

    self::assertSame([], $offenders);
  }

  #[Test]
  public function everyMediaHandlerMatchesAnExistingEvent(): void {
    $offenders = [];
    $handled = [];

    foreach (self::files('src') as $path => $source) {
      \preg_match_all(self::MEDIA_HANDLER, $source, $matches);

      foreach ($matches[1] as $event) {
        $handled[] = $event;

        if (!\class_exists(self::EVENTS . $event)) {
          $offenders[] = $path . ' handles ' . $event;
        }
      }
    }

    self::assertSame([], $offenders);
    self::assertContains('MediaWasDeleted', $handled);
  }

  /**
   * @param list<string> $events
   */
  #[Test]
  #[DataProvider('consumers')]
  public function theConsumerListensToTheMediaEvents(string $consumer, array $events): void {
    $class = self::declared($consumer);

    foreach ($events as $event) {
      self::assertTrue(\class_exists(self::EVENTS . $event), self::EVENTS . $event . ' does not exist');
      self::assertTrue(\method_exists($class, 'handle' . $event), $consumer . ' does not handle ' . $event);
    }
  }

  /**
   * @return iterable<string, array{string, list<string>}>
   */
  public static function consumers(): iterable {
    yield 'projection' => ['MediaProjection', [
      'MediaWasCreated',
      'MediaWasDeleted',
      'MediaAttributesWasUpdated',
      'MediaLicenseWasUpdated',
      'MediaMetadataWasUpdated',
    ]];
    yield 'tags' => ['TagProjection', ['MediaWasTagged', 'MediaWasUntagged', 'MediaTagsWereReassigned']];
    yield 'files' => ['FileCleanupHandler', ['MediaWasDeleted']];
    yield 'shares' => ['ShareRevoker', ['MediaWasDeleted']];
  }

  #[Test]
  #[DataProvider('moved')]
  public function theClassBelongsToTheMediaModule(string $name): void {
    self::assertStringStartsWith('Slink\\Media\\', self::declared($name));
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function moved(): iterable {
    $names = [
      'UpdateMediaCommand',
      'TagMediaCommand',
      'UntagMediaCommand',
      'DeleteMediaCommand',
      'BatchDeleteMediaCommand',
      'BatchReassignMediaCommand',
      'MediaProjection',
      'FileCleanupHandler',
      'MediaTagAssigner',
      'MediaPurger',
    ];

    foreach ($names as $name) {
      yield $name => [$name];
    }
  }

  private static function declared(string $name): string {
    foreach (self::files('src') as $path => $source) {
      if (\basename($path) !== $name . '.php') {
        continue;
      }

      self::assertSame(1, \preg_match('/^namespace (.+);$/m', $source, $match), $path . ' declares no namespace');

      return ($match[1] ?? '') . '\\' . $name;
    }

    self::fail($name . ' does not exist');
  }

  /**
   * @return array<string, string>
   */
  private static function files(string $folder): array {
    $directory = \dirname(__DIR__, 4) . '/' . $folder;
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
    $files = [];

    foreach ($iterator as $file) {
      self::assertInstanceOf(\SplFileInfo::class, $file);

      if ($file->getExtension() === 'php') {
        $files[$file->getPathname()] = (string) \file_get_contents($file->getPathname());
      }
    }

    self::assertNotSame([], $files);

    return $files;
  }
}
