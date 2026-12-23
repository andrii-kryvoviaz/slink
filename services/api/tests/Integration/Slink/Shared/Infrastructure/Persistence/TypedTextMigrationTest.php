<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\NullLogger;
use Slink\Collection\Domain\Collection;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20261223231045;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261223195847;
use Slink\Shared\Infrastructure\Persistence\EventStore\SnapshotRepositoryFactory;
use Slink\User\Application\Command\CreateUser\CreateUserCommand;
use Slink\User\Domain\Enum\UserStatus;
use Tests\Integration\Http\HttpTestCase;

final class TypedTextMigrationTest extends HttpTestCase {
  private const int FLAGS = ENT_QUOTES | ENT_HTML5;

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
  public function runnerAppliesItOnceAndLeavesTheEventsAlone(): void {
    $this->write('&copy; &lt;');
    $this->store('© <');
    $events = $this->events();
    $runner = $this->runner();
    self::assertContains(Migration20261223231045::class, $this->pending());

    $runner->execute($this->migration());

    self::assertNotContains(Migration20261223231045::class, $this->pending());
    self::assertSame(\array_fill(0, 6, '&copy; &lt;'), $this->texts());

    $changes = $this->changes();
    $this->migration()->up();

    self::assertSame($changes, $this->changes());
    self::assertSame(\array_fill(0, 6, '&copy; &lt;'), $this->texts());
    self::assertSame($events, $this->events());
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
    $dates = ['created_at' => $date, 'updated_at' => $date];
    $this->connection()->update('collection', ['name' => 'Don&apos;t &lt;', 'description' => 'Don&apos;t &lt;', ...$dates], ['uuid' => $escaped]);
    $this->connection()->update('collection', $dates, ['uuid' => $raw]);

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
    $this->eventStore()->executeStatement('DELETE FROM event_store WHERE json_extract(payload, \'$.payload.name\') IS NOT NULL');
    $this->eventStore()->executeStatement(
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
  #[TestWith([[['Trip', 'Don\'t'], ['Summer', 'Don&apos;t']], ['Summer', 'Don\'t'], 1])]
  #[TestWith([[['Don\'t', 'Trip'], ['Don&apos;t', 'Summer']], ['Don\'t', 'Summer'], 1])]
  #[TestWith([[['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b'], ['Don&apos;t', 'a &amp; b']], ['Don\'t', 'a & b'], 1])]
  #[TestWith([[['Alice\'s photos', 'a & b'], ['&lt;3', '&lt;3']], ['&lt;3', '&lt;3'], 0])]
  #[TestWith([[['Don\'t', 'Don\'t'], ['Don&apos;t worry', 'Don&apos;t worry']], ['Don&apos;t worry', 'Don&apos;t worry'], 0])]
  #[TestWith([[['&lt;b', '&lt;b'], ['&lt;b', '&lt;b']], ['&lt;b', '&lt;b'], 0])]
  #[TestWith([[['plain', 'plain'], ['&lt;b', '&lt;b']], ['&lt;b', '&lt;b'], 0])]
  public function onlyAnExactEscapedCopyIsUndoneInTheRowAndTheAggregate(array $edits, array $typed, int $added): void {
    $id = $this->createEdited($this->actor('owner'), $edits);
    $events = $this->countEvents();

    $this->migration()->up();
    $changes = $this->changes();
    $this->migration()->up();

    self::assertSame($typed, $this->row($id));
    self::assertSame($typed, $this->aggregate($id));
    self::assertSame($events + $added, $this->countEvents());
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
  #[TestWith([true])]
  #[TestWith([false])]
  public function replayEndsWithTheTextOfTheRow(bool $snapshot): void {
    $id = $this->createEdited($this->actor('owner'), [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);
    if ($snapshot) {
      /** @var SnapshotRepositoryFactory $factory */
      $factory = static::getContainer()->get(SnapshotRepositoryFactory::class);
      $factory->createForAggregate(Collection::class)->storeSnapshot($this->collections()->get(ID::fromString($id)));
    }
    $snapshots = $this->eventStore()->fetchAllAssociative('SELECT * FROM snapshots');
    self::assertCount((int) $snapshot, $snapshots);

    $this->migration()->up();

    self::assertSame($snapshots, $this->eventStore()->fetchAllAssociative('SELECT * FROM snapshots'));
    self::assertSame(['Don\'t', 'a & b'], $this->row($id));
    self::assertSame(['Don\'t', 'a & b'], $this->aggregate($id));
  }

  #[Test]
  public function onlyTheRepairedCollectionGetsAnEventAndOldEventsStay(): void {
    $token = $this->actor('owner');
    $repaired = $this->createEdited($token, [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);
    $this->createEdited($token, [['Don\'t', 'a & b'], ['&lt;3', 'c & d']]);
    $before = $this->eventStore()->fetchAllAssociative('SELECT * FROM event_store ORDER BY rowid');

    $this->migration()->up();
    $after = $this->eventStore()->fetchAllAssociative('SELECT * FROM event_store ORDER BY rowid');
    $this->migration()->up();

    self::assertSame($before, \array_slice($after, 0, \count($before)));
    self::assertSame([$repaired], \array_column(\array_slice($after, \count($before)), 'aggregate_root_id'));
    self::assertSame($after, $this->eventStore()->fetchAllAssociative('SELECT * FROM event_store ORDER BY rowid'));
  }

  #[Test]
  public function rerunAfterARolledBackRunEndsAsTyped(): void {
    $id = $this->createEdited($this->actor('owner'), [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']]);
    $events = $this->countEvents();
    $this->connection()->beginTransaction();
    $this->migration()->up();
    $this->connection()->rollBack();
    self::assertSame(['Don&apos;t', 'a &amp; b'], $this->row($id));

    $this->migration()->up();

    self::assertSame(['Don\'t', 'a & b'], $this->row($id));
    self::assertSame(['Don\'t', 'a & b'], $this->aggregate($id));
    self::assertSame($events + 1, $this->countEvents());
  }

  #[Test]
  public function leftoversOfDeletedUsersAndCollectionsDoNotBreakIt(): void {
    $echoed = [['Don\'t', 'a & b'], ['Don&apos;t', 'a &amp; b']];
    $token = $this->actor('owner');
    $deleted = $this->createEdited($token, $echoed);
    self::assertLessThan(300, $this->requestJson('DELETE', '/api/collection', $token, ['id' => $deleted]));
    $orphan = $this->createEdited($token, $echoed);
    $rowOnly = $this->createEdited($token, $echoed);
    $this->eventStore()->delete('event_store', ['aggregate_root_id' => $rowOnly]);
    $this->connection()->executeStatement('PRAGMA foreign_keys = OFF');
    $this->connection()->executeStatement('DELETE FROM "user"');
    $this->entities()->clear();
    $events = $this->countEvents();

    $this->migration()->up();

    self::assertSame($events + 1, $this->countEvents());
    self::assertSame(['Don\'t', 'a & b'], $this->row($orphan));
    self::assertSame(['Don&apos;t', 'a &amp; b'], $this->row($rowOnly));
    self::assertSame([], $this->row($deleted));
  }

  #[Test]
  public function rowsOfTheLastReleaseEndAsTypedAfterBothMigrations(): void {
    $token = $this->write('Don\'t &lt;');
    $this->editCollection($token, $this->id('collection'), 'Don&apos;t &lt;');
    $this->store('Don&apos;t &lt;');

    $schemaMigration = new Version20261223195847($this->connection(), new NullLogger());
    $schemaMigration->up(new Schema());
    foreach ($schemaMigration->getSql() as $query) {
      $this->connection()->executeStatement($query->getStatement());
    }
    $runner = $this->runner();
    $runner->ensureTable();
    $runner->execute($this->migration());

    self::assertSame(\array_fill(0, 6, 'Don\'t &lt;'), $this->texts());
  }

  #[Test]
  public function purgedUserStaysPurged(): void {
    $ownerId = $this->createUserWithDisplayName('owner@local.test', '&lt;owner', '&lt;owner');
    $nonOwnerId = $this->createUserWithDisplayName('non-owner@local.test', '&lt;other', '&lt;other');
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
      $this->eventStore()->executeStatement(
        'UPDATE event_store SET payload = json_set(payload, \'$.payload.username\', ?) WHERE aggregate_root_id = ?',
        [$username, $id],
      );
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
    $this->uploadImage($token, false);
    $this->createCollection($token);
    $this->edit($token, $text);

    return $token;
  }

  private function edit(string $token, string $text): void {
    self::assertSame(204, $this->requestJson('PATCH', '/api/image/' . $this->id('image'), $token, ['description' => $text, 'alt' => $text]));

    $this->editCollection($token, $this->id('collection'), $text);
  }

  private function editCollection(string $token, string $id, string $text): void {
    self::assertContains(
      $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => $text, 'description' => $text]),
      [200, 204],
    );
  }

  /**
   * @param non-empty-list<array{string, string}> $edits
   */
  private function createEdited(string $token, array $edits): string {
    [$name, $description] = \array_shift($edits);
    self::assertSame(201, $this->requestJson('POST', '/api/collection', $token, ['name' => $name, 'description' => $description]));
    $id = $this->extractId((string) $this->client->getResponse()->getContent());

    foreach ($edits as [$name, $description]) {
      self::assertLessThan(
        300,
        $this->requestJson('PATCH', '/api/collection', $token, ['id' => $id, 'name' => $name, 'description' => $description]),
      );
    }

    return $id;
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
    $this->connection()->executeStatement('UPDATE image SET description = :text, alt = :text', ['text' => $text]);
    $this->connection()->executeStatement('UPDATE collection SET name = :text, description = :text', ['text' => $text]);
  }

  /**
   * @return list<mixed>
   */
  private function texts(): array {
    return $this->connection()->fetchNumeric(
      'SELECT u.username, u.display_name, i.description, i.alt, c.name, c.description FROM "user" u, image i, collection c',
    ) ?: [];
  }

  /**
   * @return array<string, mixed>
   */
  private function user(string $id): array {
    return $this->connection()->fetchAssociative('SELECT * FROM "user" WHERE uuid = ?', [$id]) ?: [];
  }

  /**
   * @return list<list<array<string, mixed>>>
   */
  private function events(): array {
    return [
      $this->eventStore()->fetchAllAssociative('SELECT * FROM event_store ORDER BY aggregate_root_id, version'),
      $this->eventStore()->fetchAllAssociative('SELECT * FROM snapshots ORDER BY id'),
    ];
  }

  private function countEvents(): int {
    return (int) $this->eventStore()->fetchOne('SELECT COUNT(*) FROM event_store');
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

  private function migration(): Migration20261223231045 {
    $migration = $this->runner()->findByVersion(Migration20261223231045::class);
    self::assertInstanceOf(Migration20261223231045::class, $migration);

    return $migration;
  }

  private function runner(): DataMigrationRunner {
    /** @var DataMigrationRunner $runner */
    $runner = static::getContainer()->get(DataMigrationRunner::class);

    return $runner;
  }

  private function connection(): Connection {
    /** @var Connection $connection */
    $connection = static::getContainer()->get('doctrine.dbal.read_model_connection');

    return $connection;
  }

  private function eventStore(): Connection {
    /** @var Connection $connection */
    $connection = static::getContainer()->get('doctrine.dbal.event_store_connection');

    return $connection;
  }
}
