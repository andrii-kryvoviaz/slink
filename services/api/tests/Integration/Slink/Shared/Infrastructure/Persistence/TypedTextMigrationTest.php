<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\AbstractLogger;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20260416032039;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20260416155324;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20261223231045;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20261224191829;
use Slink\User\Application\Command\CreateUser\CreateUserCommand;
use Slink\User\Domain\Enum\UserStatus;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Console\Boot\SeedsLegacyEventStore;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Migration\Baseline;

final class TypedTextMigrationTest extends HttpTestCase {
  use RollsBackToPreviousRelease;
  use SeedsLegacyEventStore;

  private const int FLAGS = ENT_QUOTES | ENT_HTML5;
  private const string USER_CREATED = 'slink.user.domain.event.user_was_created';
  private const string IMAGE_CREATED = 'slink.image.domain.event.image_was_created';
  private const string IMAGE_UPDATED = 'slink.image.domain.event.image_attributes_was_updated';
  private const string COLLECTION_CREATED = 'slink.collection.domain.event.collection_was_created';
  private const string COLLECTION_UPDATED = 'slink.collection.domain.event.collection_was_updated';

  /** @var list<class-string> */
  private const array RELEASED = [
    Migration20260416032039::class,
    Migration20260416155324::class,
    Migration20261223231045::class,
    Migration20261224191829::class,
  ];

  /** @var array<string, int> */
  private array $versions = [];

  protected function setUp(): void {
    parent::setUp();

    $this->seedLegacyStore();
  }

  protected function tearDown(): void {
    $this->removeLegacyStore();

    parent::tearDown();
  }

  #[Test]
  #[TestWith(['&lt;b'])]
  #[TestWith(['&copy;'])]
  #[TestWith(['&amp;lt;'])]
  #[TestWith(['Don\'t <b>'])]
  #[TestWith(['&hearts; ♥ 😀'])]
  public function everyFieldEndsAsTypedWhateverFormTheRowHolds(string $typed): void {
    $this->write($typed);
    $decoded = \html_entity_decode($typed, self::FLAGS);

    foreach ([
      'raw' => $typed,
      'decoded' => $decoded,
      'escaped' => \htmlspecialchars($decoded, self::FLAGS),
    ] as $form => $stored) {
      $this->store($stored);
      $this->migration()->up();

      self::assertSame(\array_fill(0, 6, $typed), $this->texts(), $form);
    }
  }

  #[Test]
  public function runnerAppliesItOnceAndLeavesTheStoreAlone(): void {
    $this->useEnv(['ES_DATABASE_URL' => $this->legacyStoreUrl()]);
    $this->write('&copy; &lt;');
    $this->store('© <');
    $files = $this->legacyStoreFiles();
    $runner = $this->runner();
    self::assertContains(Migration20261223231045::class, $this->pending());

    $migration = $runner->findByVersion(Migration20261223231045::class);
    self::assertNotNull($migration);
    $runner->execute($migration);

    self::assertNotContains(Migration20261223231045::class, $this->pending());
    self::assertSame(\array_fill(0, 6, '&copy; &lt;'), $this->texts());

    $changes = $this->changes();
    $this->migration()->up();

    self::assertSame($changes, $this->changes());
    self::assertSame(\array_fill(0, 6, '&copy; &lt;'), $this->texts());
    self::assertSame($files, $this->legacyStoreFiles());
  }

  #[Test]
  public function latestEventWins(): void {
    $token = $this->write('&lt;first');
    $this->edit($token, '&copy; last');
    $this->store('© last');
    $this->connection()->executeStatement('UPDATE "user" SET username = \'<first\', display_name = \'<first\'');

    $this->migration()->up();

    self::assertSame(['&lt;first', '&lt;first', ...\array_fill(0, 4, '&copy; last')], $this->texts());
  }

  #[Test]
  #[TestWith(['2026-02-01 10:00:00'])]
  #[TestWith(['2026-12-01 10:00:00'])]
  public function collectionDatesDoNotMatter(string $date): void {
    $token = $this->actor('owner');
    $escaped = $this->createCollection($token);
    $raw = $this->createCollection($token);
    $this->editCollection($token, $escaped, 'Don\'t &lt;');
    $this->editCollection($token, $raw, 'Don\'t &lt;');
    $this->connection()->update('collection', ['name' => 'Don&apos;t &lt;', 'description' => 'Don&apos;t &lt;'], ['uuid' => $escaped]);
    $this->connection()->executeStatement('UPDATE collection SET updated_at = ?', [$date]);
    $this->connection()->executeStatement('UPDATE resource SET created_at = ?', [$date]);

    $this->migration()->up();

    self::assertSame(
      \array_fill(0, 2, ['name' => 'Don\'t &lt;', 'description' => 'Don\'t &lt;']),
      $this->connection()->fetchAllAssociative('SELECT name, description FROM collection'),
    );
  }

  #[Test]
  public function rowThatIsNotAFormOfItsLatestEventIsLeftAlone(): void {
    $this->write('&lt;b');
    $this->store('changed <b');

    $this->migration()->up();

    self::assertSame(\array_fill(0, 6, 'changed <b'), $this->texts());
  }

  #[Test]
  public function rowWithoutTheTextInItsEventsIsLeftAlone(): void {
    $this->write('&lt;b');
    $this->legacyStore()->exec('DELETE FROM event_store WHERE json_extract(payload, \'$.payload.name\') IS NOT NULL');
    $this->legacyStore()->exec(
      'UPDATE event_store SET payload = json_remove(payload, \'$.payload.username\', \'$.payload.attributes.alt\')',
    );
    $this->store('<b');

    $this->migration()->up();

    self::assertSame(['<b', '&lt;b', '&lt;b', '<b', '<b', '<b'], $this->texts());
  }

  /**
   * @param non-empty-list<array{string, string}> $edits
   * @param array{string, string} $typed
   */
  #[Test]
  #[TestWith([[['Trip', 'Don\'t'], ['Summer', 'Don&apos;t']], ['Summer', 'Don\'t']])]
  #[TestWith([[['Don\'t', 'Trip'], ['Don&apos;t', 'Summer']], ['Don\'t', 'Summer']])]
  #[TestWith([[['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b'], ['Don&apos;t', 'a &amp; b']], ['Don\'t', 'a & b']])]
  #[TestWith([[['Alice\'s photos', 'a & b'], ['&lt;3', '&lt;3']], ['&lt;3', '&lt;3']])]
  #[TestWith([[['Don\'t', 'Don\'t'], ['Don&apos;t worry', 'Don&apos;t worry']], ['Don&apos;t worry', 'Don&apos;t worry']])]
  #[TestWith([[['&lt;b', '&lt;b'], ['&lt;b', '&lt;b']], ['&lt;b', '&lt;b']])]
  #[TestWith([[['plain', 'plain'], ['&lt;b', '&lt;b']], ['&lt;b', '&lt;b']])]
  public function onlyAnExactEscapedCopyIsUndoneInTheRowAndTheAggregate(array $edits, array $typed): void {
    $id = $this->createEdited($this->actor('owner'), $edits);

    $this->migration()->up();
    $changes = $this->changes();
    $this->migration()->up();

    self::assertSame($typed, $this->row($id));
    self::assertSame($typed, $this->aggregate($id));
    self::assertSame($changes, $this->changes());
  }

  #[Test]
  public function laterEditsKeepTheRepairedText(): void {
    $token = $this->actor('owner');
    $id = $this->createEdited($token, [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);

    $this->migration()->up();

    self::assertLessThan(300, $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'description' => 'c & d']));
    self::assertSame(['Don\'t', 'c & d'], $this->row($id));

    self::assertLessThan(300, $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => 'Trip']));
    self::assertSame(['Trip', 'c & d'], $this->row($id));
  }

  #[Test]
  public function renameKeepsTheRepairedDescription(): void {
    $token = $this->actor('owner');
    $id = $this->createEdited($token, [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);

    $this->migration()->up();

    self::assertLessThan(300, $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => 'Trip']));
    self::assertSame(['Trip', 'a & b'], $this->row($id));
  }

  #[Test]
  public function collectionEditedAfterTheStoreWasRetiredKeepsItsText(): void {
    $token = $this->actor('owner');
    $id = $this->createEdited($token, [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);
    self::assertLessThan(300, $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => 'Trip']));

    $this->migration()->up();

    self::assertSame(['Trip', 'a & b'], $this->row($id));
  }

  #[Test]
  public function onlyTheEchoedCollectionIsChangedAndKeepsItsDates(): void {
    $token = $this->actor('owner');
    $repaired = $this->createEdited($token, [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);
    $this->createEdited($token, [['Don\'t', 'a & b'], ['&lt;3', 'c & d']]);
    $before = $this->collectionRows();
    $files = $this->legacyStoreFiles();

    $this->migration()->up();

    $expected = $before;
    $expected[$repaired] = [...$before[$repaired], 'name' => 'Don\'t', 'description' => 'a & b'];
    self::assertSame($expected, $this->collectionRows());
    self::assertSame($files, $this->legacyStoreFiles());
  }

  #[Test]
  public function rerunAfterARolledBackRunEndsAsTyped(): void {
    $id = $this->createEdited($this->actor('owner'), [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);
    $this->connection()->beginTransaction();
    $this->migration()->up();
    $this->connection()->rollBack();
    self::assertSame(['Don&apos;t', 'a &amp; b'], $this->row($id));

    $this->migration()->up();

    self::assertSame(['Don\'t', 'a & b'], $this->row($id));
    self::assertSame(['Don\'t', 'a & b'], $this->aggregate($id));
  }

  #[Test]
  public function leftoversOfDeletedUsersAndCollectionsDoNotBreakIt(): void {
    $echoed = [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']];
    $token = $this->actor('owner');
    $deleted = $this->createEdited($token, $echoed);
    self::assertLessThan(300, $this->requestJson('DELETE', '/api/collection', $token, ['id' => $deleted]));
    $orphan = $this->createEdited($token, $echoed);
    $rowOnly = $this->createEdited($token, $echoed);
    $this->legacyStore()->prepare('DELETE FROM event_store WHERE aggregate_root_id = ?')->execute([$rowOnly]);
    $this->connection()->executeStatement('PRAGMA foreign_keys = OFF');
    $this->connection()->executeStatement('DELETE FROM "user"');
    $this->entities()->clear();

    $this->migration()->up();

    self::assertSame(['Don\'t', 'a & b'], $this->row($orphan));
    self::assertSame(['Don&apos;t', 'a &amp; b'], $this->row($rowOnly));
    self::assertSame([], $this->row($deleted));
  }

  #[Test]
  public function installThatNeverRanTheTextMigrationsEndsAsTypedAfterOneBoot(): void {
    $this->useEnv([
      'ES_DATABASE_URL' => $this->legacyStoreUrl(),
      'ADMIN_USERNAME' => 'Don\'t &lt;',
      'ADMIN_EMAIL' => 'owner@local.test',
    ]);
    $token = $this->write('Don\'t &lt;');
    $this->editCollection($token, $this->id('collection'), 'Don&apos;t &lt;');
    $commentId = $this->postComment($token, $this->id('media'), 'Don\'t &lt;');
    $this->store('Don&apos;t &lt;');
    $this->connection()->update('comment', ['content' => 'Don&apos;t &amp;lt;'], ['uuid' => $commentId]);
    $this->rollBackToPreviousRelease();
    self::assertContains(Migration20261223231045::class, $this->pending());

    $report = $this->bootReport();

    self::assertSame([], $report->details(BootStatus::Fail));
    self::assertSame([], $this->pending());
    self::assertSame(\array_fill(0, 6, 'Don\'t &lt;'), $this->texts());
    self::assertSame('Don\'t &lt;', $this->connection()->fetchOne('SELECT content FROM comment'));
    self::assertSame(
      1,
      (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM user_to_role WHERE role = \'ROLE_ADMIN\''),
    );
    self::assertNotSame('', $this->login('Don\'t &lt;', self::PASSWORD));
  }

  #[Test]
  public function aDatabaseThatRanTheTextMigrationsKeepsItsTextThroughTheUpgrade(): void {
    $this->useEnv(['ES_DATABASE_URL' => $this->legacyStoreUrl()]);
    $token = $this->write('&copy; &lt;');
    $this->store('© <');
    $commentId = $this->postComment($token, $this->id('media'), '&lt;');
    $this->connection()->executeStatement('UPDATE "user" SET token_version = 3');
    $this->rollBackToPreviousRelease('v1.14.9');
    $runner = $this->runner();
    $runner->ensureTable();

    foreach (self::RELEASED as $migration) {
      $this->connection()->insert('data_migration_versions', ['version' => $migration, 'executed_at' => '2026-12-25 10:00:00']);
    }

    $report = $this->bootReport();

    self::assertSame([], $report->details(BootStatus::Fail));
    self::assertSame([], $this->pending());
    self::assertSame(\array_fill(0, 6, '© <'), $this->texts());
    self::assertSame('&lt;', $this->connection()->fetchOne('SELECT content FROM comment WHERE uuid = ?', [$commentId]));
    self::assertSame([3], \array_unique(\array_map(\intval(...), $this->connection()->fetchFirstColumn('SELECT token_version FROM "user"'))));
  }

  #[Test]
  public function anEmptyDatabaseRunsEveryMigrationInOneBoot(): void {
    $this->start(Baseline::empty());
    $this->useEnv([]);

    $report = $this->bootReport();

    self::assertSame([], $report->details(BootStatus::Fail));
    self::assertSame([], $this->pending());
    self::assertSame([], $this->texts());
  }

  #[Test]
  #[TestWith([null])]
  #[TestWith([''])]
  #[TestWith(['not a database at all, only some text'])]
  public function missingOrUnreadableStoreChangesNothingAndIsLogged(?string $content): void {
    $this->write('&lt;b');
    $this->store('<b');
    \unlink($this->legacyStorePath());
    if ($content !== null) {
      \file_put_contents($this->legacyStorePath(), $content);
    }
    $changes = $this->changes();
    /** @var \ArrayObject<int, string> $warnings */
    $warnings = new \ArrayObject();

    $this->migration($warnings)->up();

    self::assertSame($changes, $this->changes());
    self::assertSame(\array_fill(0, 6, '<b'), $this->texts());
    self::assertCount(1, $warnings);
    self::assertSame($content !== null, \is_file($this->legacyStorePath()));
  }

  #[Test]
  public function freshInstallWithoutAStoreLogsNothing(): void {
    $this->removeLegacyStore();
    /** @var \ArrayObject<int, string> $warnings */
    $warnings = new \ArrayObject();

    $this->migration($warnings)->up();

    self::assertCount(0, $warnings);
  }

  #[Test]
  public function purgedUserStaysPurged(): void {
    $ownerId = $this->createUserWithDisplayName('owner@local.test', '&lt;owner', '&lt;owner');
    $nonOwnerId = $this->createUserWithDisplayName('non-owner@local.test', '&lt;other', '&lt;other');
    $this->recordUser($ownerId, '&lt;owner');
    $this->recordUser($nonOwnerId, '&lt;other');
    self::assertSame(204, $this->apiRequest('DELETE', '/api/user/' . $ownerId, $this->actor('admin')));
    $this->connection()->update('"user"', ['display_name' => 'removed'], ['uuid' => $ownerId]);
    $this->connection()->update('"user"', ['username' => '<other'], ['uuid' => $nonOwnerId]);
    $purged = $this->user($ownerId);
    self::assertNull($purged['username']);

    $this->migration()->up();

    self::assertSame('&lt;other', $this->user($nonOwnerId)['username']);
    self::assertSame($purged, $this->user($ownerId));
  }

  #[Test]
  public function usernamesThatPassThroughEachOtherStayUnique(): void {
    $ids = [];
    foreach (['first', 'second', 'third'] as $name) {
      $ids[] = $this->createUser($name . '@local.test', $name, self::PASSWORD);
    }
    \sort($ids);
    $typed = \array_combine($ids, ['a&amp;amp;b', 'a&amp;amp;amp;b', 'a&amp;b']);
    foreach ($typed as $id => $username) {
      $this->recordUser($id, $username);
      $this->connection()->update('"user"', ['username' => \html_entity_decode($username, self::FLAGS)], ['uuid' => $id]);
    }

    $runner = $this->runner();
    $runner->ensureTable();
    $runner->execute($this->migration());

    self::assertSame($typed, $this->connection()->fetchAllKeyValue('SELECT uuid, username FROM "user" ORDER BY uuid'));

    $this->expectException(UniqueConstraintViolationException::class);
    $this->connection()->update('"user"', ['username' => 'a&amp;b'], ['uuid' => $ids[0]]);
  }

  private function write(string $text): string {
    $this->commandBus()->handle(new CreateUserCommand('owner@local.test', self::PASSWORD, $text, $text, UserStatus::Active));
    $token = $this->login($text, self::PASSWORD);
    $this->recordUser($this->id('"user"'), $text);
    $this->record(self::IMAGE_CREATED, $this->uploadImage($token, false), ['attributes' => ['description' => '', 'alt' => '']]);
    $this->recordCollection(self::COLLECTION_CREATED, $this->createCollection($token), 'functional-collection', '');
    $this->edit($token, $text);

    return $token;
  }

  private function edit(string $token, string $text): void {
    self::assertSame(204, $this->requestJson('PATCH', '/api/image/' . $this->id('media'), $token, ['description' => $text, 'alt' => $text]));
    $this->record(self::IMAGE_UPDATED, $this->id('media'), ['attributes' => ['description' => $text, 'alt' => $text]]);

    $this->editCollection($token, $this->id('collection'), $text);
  }

  private function editCollection(string $token, string $id, string $text): void {
    self::assertContains(
      $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => $text, 'description' => $text]),
      [200, 204],
    );
    $this->recordCollection(self::COLLECTION_UPDATED, $id, $text, $text);
  }

  /**
   * @param non-empty-list<array{string, string}> $edits
   */
  private function createEdited(string $token, array $edits): string {
    [$name, $description] = \array_shift($edits);
    self::assertSame(201, $this->requestJson('POST', '/api/collection', $token, ['name' => $name, 'description' => $description]));
    $id = $this->extractId((string) $this->client->getResponse()->getContent());
    $this->recordCollection(self::COLLECTION_CREATED, $id, $name, $description);

    foreach ($edits as [$name, $description]) {
      self::assertLessThan(
        300,
        $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => $name, 'description' => $description]),
      );
      $this->recordCollection(self::COLLECTION_UPDATED, $id, $name, $description);
    }

    return $id;
  }

  private function recordUser(string $id, string $text): void {
    $this->record(self::USER_CREATED, $id, ['username' => $text, 'displayName' => $text]);
  }

  private function recordCollection(string $event, string $id, string $name, string $description): void {
    $this->record($event, $id, ['name' => $name, 'description' => $description]);
  }

  /**
   * @param array<string, mixed> $payload
   */
  private function record(string $event, string $id, array $payload): void {
    $version = ($this->versions[$id] ?? 0) + 1;
    $this->versions[$id] = $version;

    $statement = $this->legacyStore()->prepare('INSERT INTO event_store (event_id, aggregate_root_id, version, payload) VALUES (?, ?, ?, ?)');
    $statement->execute([
      ID::generate()->toString(),
      $id,
      $version,
      \json_encode(['headers' => ['__event_type' => $event], 'payload' => $payload], JSON_THROW_ON_ERROR),
    ]);
  }

  /**
   * @param array<string, string> $body
   */
  private function requestJson(string $method, string $path, string $token, array $body): int {
    return $this->apiRequest($method, $path, $token, ['CONTENT_TYPE' => 'application/json'], \json_encode($body, JSON_THROW_ON_ERROR));
  }

  private function id(string $table): string {
    $id = $this->connection()->fetchOne(\sprintf('SELECT uuid FROM %s', $table));
    self::assertIsString($id);

    return $id;
  }

  private function store(string $text): void {
    $this->connection()->executeStatement('UPDATE "user" SET username = :text, display_name = :text', ['text' => $text]);
    $this->connection()->executeStatement('UPDATE media SET description = :text, alt = :text', ['text' => $text]);
    $this->connection()->executeStatement('UPDATE collection SET name = :text, description = :text', ['text' => $text]);
  }

  /**
   * @return list<mixed>
   */
  private function texts(): array {
    return $this->connection()->fetchNumeric(
      'SELECT u.username, u.display_name, m.description, m.alt, c.name, c.description FROM "user" u, media m, collection c',
    ) ?: [];
  }

  /**
   * @return array<string, mixed>
   */
  private function user(string $id): array {
    return $this->connection()->fetchAssociative('SELECT * FROM "user" WHERE uuid = ?', [$id]) ?: [];
  }

  /**
   * @return array<array-key, array<string, mixed>>
   */
  private function collectionRows(): array {
    return $this->connection()->fetchAllAssociativeIndexed('SELECT uuid, * FROM collection ORDER BY uuid');
  }

  /**
   * @return list<mixed>
   */
  private function row(string $id): array {
    return $this->connection()->fetchNumeric('SELECT name, description FROM collection WHERE uuid = ?', [$id]) ?: [];
  }

  /**
   * @return array{string, string}
   */
  private function aggregate(string $id): array {
    $this->entities()->clear();
    $collection = $this->collections()->get(ID::fromString($id));

    return [$collection->getName()->toString(), $collection->getDescription()->toString()];
  }

  private function collections(): CollectionStoreRepositoryInterface {
    /** @var CollectionStoreRepositoryInterface $collections */
    $collections = static::getContainer()->get(CollectionStoreRepositoryInterface::class);

    return $collections;
  }

  private function entities(): EntityManagerInterface {
    /** @var EntityManagerInterface $entities */
    $entities = static::getContainer()->get(EntityManagerInterface::class);

    return $entities;
  }

  private function changes(): mixed {
    return $this->connection()->fetchOne('SELECT total_changes()');
  }

  /**
   * @return list<class-string>
   */
  private function pending(): array {
    return \array_map(\get_class(...), \array_values($this->runner()->getPending()));
  }

  /**
   * @param \ArrayObject<int, string>|null $warnings
   */
  private function migration(?\ArrayObject $warnings = null): Migration20261223231045 {
    $logger = new class($warnings ?? new \ArrayObject()) extends AbstractLogger {
      /**
       * @param \ArrayObject<int, string> $messages
       */
      public function __construct(private readonly \ArrayObject $messages) {}

      /**
       * @param array<mixed> $context
       */
      public function log(mixed $level, string|\Stringable $message, array $context = []): void {
        $this->messages->append((string) $message);
      }
    };

    return new Migration20261223231045($this->legacyStoreUrl(), $this->connection(), $logger);
  }

  private function runner(): DataMigrationRunner {
    /** @var DataMigrationRunner $runner */
    $runner = static::getContainer()->get(DataMigrationRunner::class);

    return $runner;
  }
}
