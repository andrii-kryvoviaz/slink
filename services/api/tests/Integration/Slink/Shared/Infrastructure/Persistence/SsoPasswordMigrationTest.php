<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\NullLogger;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20261224191829;
use Slink\User\Application\Command\PurgeUser\PurgeUserCommand;
use Slink\User\Application\Command\ResetPassword\ResetPasswordCommand;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Http\HttpTestCase;

final class SsoPasswordMigrationTest extends HttpTestCase {
  private const string EMAIL = 'owner@local.test';
  private const string USERNAME = 'owneruser';
  private const string NEW_PASSWORD = 'NewPassword2!';
  private const string CREATED = 'slink.user.domain.event.user_was_created';
  private const string LINKED = 'slink.user.domain.event.o_auth.o_auth_account_was_linked';
  private const string UNLINKED = 'slink.user.domain.event.o_auth.o_auth_account_was_unlinked';
  private const string CHANGED = 'slink.user.domain.event.user_password_was_changed';
  private const string RESET = 'slink.user.domain.event.user_password_was_reset';
  private const string SIGNED_IN = 'slink.user.domain.event.user_signed_in';
  private const string CREATED_AT = '2026-12-21T19:16:37.731076+00:00';
  private const string RECORDED_AT = '2026-12-21 19:16:37.731099+0000';
  private const string LINKED_AT = '2026-12-21T19:16:37.731087+00:00';
  private const string LINKED_LATER_AT = '2026-12-21T19:16:37.733991+00:00';

  private string $directory;
  private string $userId;
  private string $hash;

  protected function setUp(): void {
    parent::setUp();

    $this->directory = \sys_get_temp_dir() . '/slink-sso-password-' . \bin2hex(\random_bytes(6));
    new Filesystem()->mkdir($this->directory);
    $this->userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $this->hash = $this->storedPassword();
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->directory);

    parent::tearDown();
  }

  #[Test]
  #[TestWith([self::CREATED_AT, self::RECORDED_AT, self::LINKED_AT])]
  #[TestWith([self::CREATED_AT, self::RECORDED_AT, self::CREATED_AT])]
  #[TestWith(['2026-12-21T20:16:37.731076+01:00', self::RECORDED_AT, '2026-12-21T20:16:37.731087+01:00'])]
  public function accountCreatedWithSsoLosesItsRandomPassword(string $createdAt, string $recordedAt, string $linkedAt): void {
    $this->createStore();
    $this->recordCreated($createdAt, $recordedAt);
    $this->recordLinked($linkedAt);
    $this->record(self::SIGNED_IN, 3, []);
    $this->record(self::UNLINKED, 4, []);

    $this->migration()->up();

    self::assertSame('', $this->storedPassword());
  }

  #[Test]
  public function accountThatExistedBeforeItWasLinkedKeepsItsPassword(): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked(self::LINKED_LATER_AT);
    $this->record(self::UNLINKED, 3, []);

    $this->assertPasswordKept();
  }

  #[Test]
  public function accountLinkedAfterOtherEventsKeepsItsPassword(): void {
    $this->createStore();
    $this->recordCreated();
    $this->record(self::SIGNED_IN, 2, []);
    $this->recordLinked(self::LINKED_AT, 3);

    $this->assertPasswordKept();
  }

  #[Test]
  public function accountThatWasNeverLinkedKeepsItsPassword(): void {
    $this->createStore();
    $this->recordCreated();
    $this->record(self::SIGNED_IN, 2, []);

    $this->assertPasswordKept();
  }

  #[Test]
  public function accountWithoutEventsKeepsItsPassword(): void {
    $this->createStore();

    $this->assertPasswordKept();
  }

  #[Test]
  #[TestWith([null, self::RECORDED_AT, self::LINKED_AT])]
  #[TestWith([self::CREATED_AT, null, self::LINKED_AT])]
  #[TestWith([self::CREATED_AT, self::RECORDED_AT, null])]
  #[TestWith(['2026-12-21T19:16:37+00:00', '2026-12-21 19:16:37+0000', '2026-12-21T19:16:37+00:00'])]
  #[TestWith([self::CREATED_AT, self::RECORDED_AT, '2026-12-21T19:16:37.731075+00:00'])]
  public function accountWithUnclearTimesKeepsItsPassword(?string $createdAt, ?string $recordedAt, ?string $linkedAt): void {
    $this->createStore();
    $this->recordCreated($createdAt, $recordedAt);
    $this->recordLinked($linkedAt);

    $this->assertPasswordKept();
  }

  #[Test]
  #[TestWith([self::CHANGED])]
  #[TestWith([self::RESET])]
  public function accountCreatedWithSsoKeepsThePasswordItGotLater(string $event): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked();
    $this->record($event, 3, ['password' => $this->resetPassword()]);

    $this->assertPasswordKept(self::NEW_PASSWORD);
  }

  #[Test]
  public function passwordEventAloneIsEnoughToLeaveTheAccount(): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked();
    $this->record(self::RESET, 3, ['password' => HashedPassword::encode(self::NEW_PASSWORD)->toString()]);

    $this->assertPasswordKept();
  }

  #[Test]
  public function passwordSetWithoutAnEventIsKept(): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked();
    $this->resetPassword();

    $this->assertPasswordKept(self::NEW_PASSWORD);
  }

  #[Test]
  public function deletedAndPurgedAccountsStayAsTheyAre(): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked();
    $this->connection()->update('"user"', ['status' => UserStatus::Deleted->value], ['uuid' => $this->userId]);
    $deleted = $this->row();

    $this->migration()->up();
    self::assertSame($deleted, $this->row());

    $this->commandBus()->handle(new PurgeUserCommand($this->userId));
    $purged = $this->row();
    self::assertNull($purged['email']);

    $this->migration()->up();
    self::assertSame($purged, $this->row());
  }

  #[Test]
  public function secondRunChangesNothing(): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked();
    $runner = $this->runner();
    $runner->ensureTable();
    $runner->execute($this->migration());
    self::assertSame('', $this->storedPassword());
    self::assertNotContains(Migration20261224191829::class, \array_map(\get_class(...), $runner->getPending()));
    $changes = $this->connection()->fetchOne('SELECT total_changes()');

    $this->migration()->up();

    self::assertSame($changes, $this->connection()->fetchOne('SELECT total_changes()'));
    $hash = $this->resetPassword();
    $this->migration()->up();
    self::assertSame($hash, $this->storedPassword());
  }

  #[Test]
  public function storeIsOnlyRead(): void {
    $this->createStore();
    $this->recordCreated();
    $this->recordLinked();
    $before = \hash_file('sha256', $this->storePath());

    $this->migration()->up();

    self::assertSame($before, \hash_file('sha256', $this->storePath()));
  }

  #[Test]
  #[TestWith([null])]
  #[TestWith([''])]
  #[TestWith(['not a database at all, only some text'])]
  public function missingOrUnreadableStoreChangesNothing(?string $content): void {
    if ($content !== null) {
      \file_put_contents($this->storePath(), $content);
    }

    $this->assertPasswordKept();
    self::assertSame($content !== null, \is_file($this->storePath()));
  }

  #[Test]
  public function runnerKnowsIt(): void {
    self::assertInstanceOf(
      Migration20261224191829::class,
      $this->runner()->findByVersion(Migration20261224191829::class),
    );
  }

  private function assertPasswordKept(string $password = self::PASSWORD): void {
    $row = $this->row();

    $this->migration()->up();

    self::assertSame($row, $this->row());
    self::assertNotSame('', $this->login(self::USERNAME, $password));
  }

  private function createStore(): void {
    $this->store()->exec(<<<'SQL'
      CREATE TABLE event_store (
        id SERIAL PRIMARY KEY,
        event_id UUID NOT NULL,
        aggregate_root_id UUID NOT NULL,
        version INT NULL,
        payload varchar(16001) NOT NULL,
        CONSTRAINT reconstitution UNIQUE (aggregate_root_id, version)
      )
      SQL);
  }

  private function recordCreated(?string $createdAt = self::CREATED_AT, ?string $recordedAt = self::RECORDED_AT): void {
    $this->record(self::CREATED, 1, [
      'uuid' => $this->userId,
      'email' => self::EMAIL,
      'username' => self::USERNAME,
      'password' => $this->hash,
      'displayName' => self::USERNAME,
      'createdAt' => $createdAt,
      'status' => 'active',
    ], $recordedAt);
  }

  private function recordLinked(?string $linkedAt = self::LINKED_AT, int $version = 2): void {
    $this->record(self::LINKED, $version, [
      'userId' => $this->userId,
      'linkId' => '00000000-0000-4000-8000-000000000001',
      'providerSlug' => 'acme',
      'providerUserId' => 'subject-owner',
      'providerEmail' => self::EMAIL,
      'linkedAt' => $linkedAt,
    ]);
  }

  /**
   * @param array<string, string|null> $payload
   */
  private function record(string $event, int $version, array $payload, ?string $recordedAt = '2026-12-21 19:16:37.734000+0000'): void {
    $statement = $this->store()->prepare('INSERT INTO event_store (event_id, aggregate_root_id, version, payload) VALUES (?, ?, ?, ?)');
    $statement->execute([
      \sprintf('00000000-0000-4000-8000-%012d', $version),
      $this->userId,
      $version,
      \json_encode([
        'headers' => [
          '__event_type' => $event,
          '__time_of_recording' => $recordedAt,
          '__aggregate_root_id' => $this->userId,
          '__aggregate_root_version' => $version,
        ],
        'payload' => $payload,
      ], JSON_THROW_ON_ERROR),
    ]);
  }

  private function store(): \PDO {
    return new \PDO('sqlite:' . $this->storePath(), options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
  }

  private function storePath(): string {
    return $this->directory . '/slink_store.db';
  }

  private function resetPassword(): string {
    $this->commandBus()->handle(new ResetPasswordCommand(self::EMAIL, self::NEW_PASSWORD));

    return $this->storedPassword();
  }

  private function storedPassword(): string {
    $password = $this->row()['password'];
    self::assertIsString($password);

    return $password;
  }

  /**
   * @return array<string, mixed>
   */
  private function row(): array {
    return $this->connection()->fetchAssociative('SELECT * FROM "user" WHERE uuid = ?', [$this->userId]) ?: [];
  }

  private function migration(): Migration20261224191829 {
    return new Migration20261224191829('sqlite:///' . $this->storePath(), $this->connection(), new NullLogger());
  }

  private function runner(): DataMigrationRunner {
    /** @var DataMigrationRunner $runner */
    $runner = static::getContainer()->get(DataMigrationRunner::class);

    return $runner;
  }

  private function connection(): Connection {
    /** @var Connection $connection */
    $connection = static::getContainer()->get(Connection::class);

    return $connection;
  }
}
