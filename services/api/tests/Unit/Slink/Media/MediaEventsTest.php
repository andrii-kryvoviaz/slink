<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Command\BatchDeleteMedia\BatchDeleteMediaCommand;
use Slink\Media\Application\Command\ChangeCollections\ChangeCollectionsCommand;
use Slink\Media\Application\Command\ChangeTags\ChangeTagsCommand;
use Slink\Media\Application\Command\ChangeVisibility\ChangeVisibilityCommand;
use Slink\Media\Application\Command\DeleteMedia\DeleteMediaCommand;
use Slink\Media\Application\Command\TagMedia\TagMediaCommand;
use Slink\Media\Application\Command\UntagMedia\UntagMediaCommand;
use Slink\Media\Application\Command\UpdateMedia\UpdateMediaCommand;
use Slink\Media\Application\Service\MediaTagAssigner;
use Slink\Media\Infrastructure\EventConsumer\MediaPurger;
use Slink\Media\Infrastructure\EventListener\FileCleanupListener;
use Slink\Media\Infrastructure\ReadModel\Projection\MediaProjection;
use Slink\Share\Infrastructure\EventConsumer\ShareRevoker;
use Slink\Tag\Infrastructure\ReadModel\Projection\TagProjection;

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
   * @param class-string $consumer
   * @param list<string> $events
   */
  #[Test]
  #[DataProvider('consumers')]
  public function theConsumerListensToTheMediaEvents(string $consumer, array $events): void {
    foreach ($events as $event) {
      self::assertTrue(\class_exists(self::EVENTS . $event), self::EVENTS . $event . ' does not exist');
      self::assertTrue(\method_exists($consumer, 'handle' . $event), $consumer . ' does not handle ' . $event);
    }
  }

  /**
   * @return iterable<string, array{class-string, list<string>}>
   */
  public static function consumers(): iterable {
    yield 'projection' => [MediaProjection::class, [
      'MediaWasCreated',
      'MediaWasDeleted',
      'MediaAttributesWasUpdated',
      'MediaLicenseWasUpdated',
      'MediaMetadataWasUpdated',
      'MediaPosterWasUpdated',
    ]];
    yield 'tags' => [TagProjection::class, ['MediaWasTagged', 'MediaWasUntagged', 'MediaTagsWereReassigned']];
    yield 'shares' => [ShareRevoker::class, ['MediaWasDeleted']];
  }

  /**
   * @param class-string $name
   */
  #[Test]
  #[DataProvider('moved')]
  public function theClassBelongsToTheMediaModule(string $name): void {
    self::assertStringStartsWith('Slink\\Media\\', $name);
  }

  /**
   * @return iterable<string, array{class-string}>
   */
  public static function moved(): iterable {
    yield 'UpdateMediaCommand' => [UpdateMediaCommand::class];
    yield 'TagMediaCommand' => [TagMediaCommand::class];
    yield 'UntagMediaCommand' => [UntagMediaCommand::class];
    yield 'DeleteMediaCommand' => [DeleteMediaCommand::class];
    yield 'BatchDeleteMediaCommand' => [BatchDeleteMediaCommand::class];
    yield 'ChangeTagsCommand' => [ChangeTagsCommand::class];
    yield 'ChangeCollectionsCommand' => [ChangeCollectionsCommand::class];
    yield 'ChangeVisibilityCommand' => [ChangeVisibilityCommand::class];
    yield 'MediaProjection' => [MediaProjection::class];
    yield 'FileCleanupListener' => [FileCleanupListener::class];
    yield 'MediaTagAssigner' => [MediaTagAssigner::class];
    yield 'MediaPurger' => [MediaPurger::class];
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
