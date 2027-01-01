<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Settings\Application\Command\SaveSettings\SaveSettingsCommand;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\EventListener\EncryptionBootstrapSubscriber;
use Slink\User\Application\Command\CreateOAuthProvider\CreateOAuthProviderCommand;
use Slink\User\Application\Command\CreateUser\CreateUserCommand;
use Slink\User\Application\Command\GrantRole\GrantRoleCommand;
use Slink\User\Domain\Enum\UserStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;

abstract class HttpTestCase extends WebTestCase {
  use ClockSensitiveTrait;

  private static string $readModelDb = '';
  protected static string $storage = '';
  private static bool $schemaProvisioned = false;

  protected KernelBrowser $client;

  #[\Override]
  protected static function getKernelClass(): string {
    return HttpTestKernel::class;
  }

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    $projectDir = \dirname(__DIR__, 3);
    $token = \getenv('TEST_TOKEN') ?: 'shared';
    $dir = $projectDir . '/var/functional-test/' . \md5((string) $token);

    if (!\is_dir($dir)) {
      \mkdir($dir, 0777, true);
    }

    self::$readModelDb = $dir . '/read_model.db';
    self::$storage = $dir . '/storage';

    self::applyDatabaseEnv();
    self::provisionSchema($projectDir);
  }

  protected function setUp(): void {
    parent::setUp();

    self::applyDatabaseEnv();
    $this->truncateDatabase();

    $this->client = static::createClient();
    $this->client->disableReboot();
    $this->client->catchExceptions(true);

    /** @var EncryptionBootstrapSubscriber $encryption */
    $encryption = static::getContainer()->get(EncryptionBootstrapSubscriber::class);
    $encryption->bootstrap();
  }

  protected function tearDown(): void {
    parent::tearDown();
    self::ensureKernelShutdown();
  }

  /**
   * @param array<string, string> $variables
   */
  protected function useEnv(array $variables): void {
    foreach ($variables as $name => $value) {
      $_ENV[$name] = $value;
      $_SERVER[$name] = $value;
    }

    self::ensureKernelShutdown();
    $this->client = static::createClient();
    $this->client->disableReboot();
    $this->client->catchExceptions(true);
  }

  private static function applyDatabaseEnv(): void {
    $readModelUrl = 'sqlite:///' . self::$readModelDb;

    $_ENV['DATABASE_URL'] = $readModelUrl;
    $_SERVER['DATABASE_URL'] = $readModelUrl;
    \putenv('DATABASE_URL=' . $readModelUrl);

    unset($_ENV['ES_DATABASE_URL'], $_SERVER['ES_DATABASE_URL']);
    \putenv('ES_DATABASE_URL');

    foreach (self::requiredEnv() as $name => $value) {
      $_ENV[$name] = $value;
      $_SERVER[$name] = $value;
      \putenv($name . '=' . $value);
    }
  }

  /**
   * @return array<string, string>
   */
  private static function requiredEnv(): array {
    return [
      'ORIGIN' => 'http://localhost',
      'TEST_STORAGE' => self::$storage,
    ];
  }

  private static function provisionSchema(string $projectDir): void {
    if (self::$schemaProvisioned) {
      return;
    }

    foreach (['', '-wal', '-shm'] as $suffix) {
      @\unlink(self::$readModelDb . $suffix);
    }
    new Filesystem()->remove(self::$storage);

    self::runConsole([
      'command' => 'doctrine:migrations:migrate',
      '--no-interaction' => true,
      '--allow-no-migration' => true,
    ]);

    self::runConsole([
      'command' => 'messenger:setup-transports',
      'transport' => 'feed',
      '--no-interaction' => true,
    ]);

    self::ensureKernelShutdown();
    self::$schemaProvisioned = true;
  }

  /**
   * @param array<string, bool|string> $command
   */
  private static function runConsole(array $command): void {
    $kernel = self::bootKernel(['environment' => 'test']);
    $application = new Application($kernel);
    $application->setAutoExit(false);

    $output = new BufferedOutput();
    $exitCode = $application->run(new ArrayInput($command), $output);

    if ($exitCode !== 0) {
      throw new \RuntimeException(\sprintf(
        "Console command failed: %s\n%s",
        (string) ($command['command'] ?? ''),
        $output->fetch(),
      ));
    }
  }

  private function truncateDatabase(): void {
    if (!\is_file(self::$readModelDb)) {
      return;
    }

    $preserved = ['user_role'];
    $pdo = new \PDO('sqlite:' . self::$readModelDb);
    $tables = $pdo->query(
      "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE 'doctrine_migration%'",
    );

    if ($tables === false) {
      return;
    }

    $names = $tables->fetchAll(\PDO::FETCH_COLUMN);
    $pdo->beginTransaction();

    foreach ($names as $table) {
      if (\in_array($table, $preserved, true)) {
        continue;
      }

      if ($table === 'feed') {
        $pdo->exec("DELETE FROM feed WHERE type <> 'explore'");

        continue;
      }

      $pdo->exec(\sprintf('DELETE FROM "%s"', $table));
    }

    $pdo->commit();
  }

  protected function isListed(string $resourceId): bool {
    /** @var VisibilityInterface $visibility */
    $visibility = static::getContainer()->get(VisibilityInterface::class);

    return $visibility->isPublic(ID::fromString($resourceId));
  }

  protected function commandBus(): CommandBusInterface {
    /** @var CommandBusInterface $bus */
    $bus = static::getContainer()->get(CommandBusInterface::class);

    return $bus;
  }

  /**
   * @param array<string, bool> $flags
   */
  protected function setAccessSettings(array $flags): void {
    $defaults = [
      'allowGuestUploads' => false,
      'allowUnauthenticatedAccess' => false,
      'requireSsl' => false,
      'requireAuthForMediaShares' => false,
      'requireAuthForCollectionShares' => false,
    ];

    $this->commandBus()->handle(new SaveSettingsCommand('access', \array_merge($defaults, $flags)));
  }

  /**
   * @param array<string, mixed> $settings
   */
  protected function saveSettings(string $category, array $settings): void {
    $this->commandBus()->handle(new SaveSettingsCommand($category, $settings));
  }

  protected function createOAuthProvider(string $slug, bool $enabled = true): string {
    /** @var string $providerId */
    $providerId = $this->commandBus()->handleSync(new CreateOAuthProviderCommand(
      name: 'SSO ' . $slug,
      slug: $slug,
      clientId: 'client-id-123',
      discoveryUrl: 'https://sso.local.test/.well-known/openid-configuration',
      clientSecret: 'client-secret-456',
      enabled: $enabled,
    ));

    return $providerId;
  }

  protected function createUser(
    string $email,
    string $username,
    string $password,
    UserStatus $status = UserStatus::Active,
  ): string {
    $command = new CreateUserCommand($email, $password, $username, $username, $status);
    $this->commandBus()->handle($command);

    return $command->getId()->toString();
  }

  protected const string PASSWORD = 'Password123!';
  protected const string SHARE_PASSWORD = 'SharePw123!';
  protected const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
  protected const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

  protected function ssoAuthorize(string $provider, string $challenge = self::CHALLENGE): int {
    return $this->apiRequest(
      'POST',
      '/api/auth/sso/authorize',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['provider' => $provider, 'code_challenge' => $challenge], JSON_THROW_ON_ERROR),
    );
  }

  protected function ssoState(string $provider): string {
    $status = $this->ssoAuthorize($provider);
    self::assertSame(200, $status, 'SSO authorize failed: ' . (string) $this->client->getResponse()->getContent());

    $state = $this->responsePayload()['state'] ?? null;
    self::assertIsString($state);

    return $state;
  }

  protected function ssoToken(string $state, ?string $verifier = self::VERIFIER): int {
    $body = ['code' => 'auth-code-123', 'state' => $state, 'iss' => null];

    if ($verifier !== null) {
      $body['code_verifier'] = $verifier;
    }

    return $this->apiRequest(
      'POST',
      '/api/auth/sso/token',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );
  }

  protected function ssoSignIn(string $provider): int {
    return $this->ssoToken($this->ssoState($provider));
  }

  protected function grantAdmin(string $userId): void {
    $this->commandBus()->handle(new GrantRoleCommand($userId, 'ROLE_ADMIN'));
  }

  protected function login(string $username, string $password): string {
    $this->client->request(
      'POST',
      '/api/auth/login',
      [],
      [],
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['username' => $username, 'password' => $password], JSON_THROW_ON_ERROR),
    );

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'Login failed: ' . (string) $response->getContent());

    /** @var array{access_token?: string, accessToken?: string, token?: string} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['access_token'] ?? $payload['accessToken'] ?? $payload['token'] ?? '';
  }

  protected function bootAdmin(): string {
    $adminId = $this->createUser('admin@local.test', 'adminuser', self::PASSWORD);
    $this->grantAdmin($adminId);

    return $this->login('adminuser', self::PASSWORD);
  }

  protected function actor(string $role): string {
    if ($role === 'admin') {
      return $this->bootAdmin();
    }

    $name = \strtolower($role);
    $this->createUser($name . '@local.test', $name . 'user', self::PASSWORD);

    return $this->login($name . 'user', self::PASSWORD);
  }

  /**
   * @return array{access_token: string, refresh_token: string}
   */
  protected function authenticateWithRefreshToken(string $username, string $password): array {
    $this->client->request(
      'POST',
      '/api/auth/login',
      [],
      [],
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['username' => $username, 'password' => $password], JSON_THROW_ON_ERROR),
    );

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'Login failed: ' . (string) $response->getContent());

    /** @var array{access_token: string, refresh_token: string} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload;
  }

  protected function refreshStatus(string $refreshToken): int {
    $this->client->request(
      'POST',
      '/api/auth/refresh',
      [],
      [],
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['refresh_token' => $refreshToken], JSON_THROW_ON_ERROR),
    );

    return $this->client->getResponse()->getStatusCode();
  }

  protected function allowRegistration(): void {
    $this->saveSettings('user', [
      'approvalRequired' => false,
      'allowRegistration' => true,
      'password' => [
        'minLength' => 8,
        'requirements' => 0,
      ],
    ]);
  }

  protected function signUp(string $email, string $username): int {
    return $this->apiRequest(
      'POST',
      '/api/auth/signup',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode([
        'email' => $email,
        'username' => $username,
        'password' => self::PASSWORD,
        'confirm' => self::PASSWORD,
      ], JSON_THROW_ON_ERROR),
    );
  }

  protected function createUserWithDisplayName(string $email, string $username, string $displayName): string {
    $command = new CreateUserCommand($email, self::PASSWORD, $username, $displayName);
    $this->commandBus()->handle($command);

    return $command->getId()->toString();
  }

  protected function updateDisplayName(string $token, string $displayName): int {
    return $this->apiRequest(
      'PATCH',
      '/api/user/profile',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['display_name' => $displayName], JSON_THROW_ON_ERROR),
    );
  }

  /**
   * @return array<string, mixed>
   */
  protected function responsePayload(): array {
    /** @var array<string, mixed> $payload */
    $payload = \json_decode(
      (string) $this->client->getResponse()->getContent(),
      true,
      512,
      JSON_THROW_ON_ERROR,
    ) ?: [];

    return $payload;
  }

  /**
   * @return list<mixed>
   */
  protected function violatedProperties(): array {
    $error = $this->responsePayload()['error'] ?? [];
    $violations = \is_array($error) ? ($error['violations'] ?? []) : [];

    return \array_column(\is_array($violations) ? $violations : [], 'property');
  }

  protected function commentPath(string $commentId): string {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $imageId = $entityManager->getConnection()->fetchOne(
      'SELECT resource_id FROM comment WHERE uuid = ?',
      [$commentId],
    );

    return \sprintf('/api/media/%s/comments/%s', $imageId, $commentId);
  }

  protected function postComment(string $token, string $imageId, string $content, ?string $referencedCommentId = null): string {
    $body = ['content' => $content];

    if ($referencedCommentId !== null) {
      $body['referencedCommentId'] = $referencedCommentId;
    }

    $status = $this->apiRequest(
      'POST',
      \sprintf('/api/media/%s/comments', $imageId),
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );

    self::assertSame(201, $status, 'Post comment failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  protected function fetchComments(string $imageId, string $token): array {
    $status = $this->apiRequest('GET', \sprintf('/api/media/%s/comments', $imageId), $token);
    self::assertSame(200, $status, 'Fetch comments failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{data: array<int, array<string, mixed>>} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'];
  }

  protected function softDelete(string $adminToken, string $userId): void {
    $status = $this->apiRequest(
      'PATCH',
      '/api/user/status',
      $adminToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $userId, 'status' => UserStatus::Deleted->value], JSON_THROW_ON_ERROR),
    );

    self::assertSame(200, $status, 'Soft delete failed: ' . (string) $this->client->getResponse()->getContent());
  }

  protected function countRowsByColumn(string $table, string $column, string $value): int {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return (int) $entityManager->getConnection()->fetchOne(
      \sprintf('SELECT COUNT(*) FROM "%s" WHERE %s = :value', $table, $column),
      ['value' => $value],
    );
  }

  protected function resourceColumn(string $id, string $column): mixed {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager->getConnection()->fetchOne(
      \sprintf('SELECT %s FROM resource WHERE uuid = :id', $column),
      ['id' => $id],
    );
  }

  protected function countOwnedRows(string $table, string $userId): int {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return (int) $entityManager->getConnection()->fetchOne(
      \sprintf('SELECT COUNT(*) FROM "%s" t JOIN resource r ON r.uuid = t.uuid WHERE r.user_id = :owner', $table),
      ['owner' => $userId],
    );
  }

  /**
   * @return array{key: string, keyId: string}
   */
  protected function createApiKey(string $token, ?string $expiresAt = null): array {
    $body = ['name' => 'integration-key'];

    if ($expiresAt !== null) {
      $body['expiresAt'] = $expiresAt;
    }

    $this->client->request(
      'POST',
      '/api/user/api-keys',
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'Create API key failed: ' . (string) $response->getContent());

    /** @var array{key: string, keyId: string} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    self::assertArrayHasKey('key', $payload);
    self::assertArrayHasKey('keyId', $payload);
    self::assertStringStartsWith('sk_', $payload['key']);

    return $payload;
  }

  protected function enableAutoPublish(string $token): void {
    $status = $this->apiRequest(
      'PATCH',
      '/api/user/preferences',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['media.externalUploadAutoPublish' => true], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], 'Enabling auto-publish failed.');
  }

  /**
   * @param array<string, string> $server
   */
  protected function apiRequest(
    string $method,
    string $path,
    ?string $token = null,
    array $server = [],
    ?string $body = null,
  ): int {
    $headers = $server;

    if ($token !== null) {
      $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    }

    $this->client->request($method, $path, [], [], $headers, $body);

    return $this->client->getResponse()->getStatusCode();
  }

  /**
   * @param array<mixed>|null $body
   */
  protected function sendJson(string $method, string $path, ?string $token = null, ?array $body = null): int {
    $encoded = null;

    if ($body !== null) {
      $encoded = \json_encode($body, JSON_THROW_ON_ERROR);
    }

    return $this->apiRequest($method, $path, $token, ['CONTENT_TYPE' => 'application/json'], $encoded);
  }

  protected function uploadImage(string $token, bool $isPublic): string {
    $file = $this->sampleImage();
    $parameters = [];

    if ($isPublic) {
      $parameters['isPublic'] = 'true';
    }

    $this->client->request(
      'POST',
      '/api/media',
      $parameters,
      ['image' => $file],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token],
    );

    $response = $this->client->getResponse();
    self::assertContains(
      $response->getStatusCode(),
      [200, 201],
      'Upload failed: ' . (string) $response->getContent(),
    );

    return $this->extractId((string) $response->getContent());
  }

  /**
   * @param array<string, string> $fields
   */
  protected function uploadVideo(string $token, UploadedFile $file, array $fields = []): string {
    $this->client->request('POST', '/api/media', $fields, ['file' => $file], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    $response = $this->client->getResponse();
    self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

    return $this->extractId((string) $response->getContent());
  }

  /**
   * @param array<string, string|array<int, string>> $fields
   */
  protected function uploadImageWithFields(string $token, array $fields, string $endpoint = '/api/media'): int {
    $this->client->request(
      'POST',
      $endpoint,
      $fields,
      ['image' => $this->sampleImage()],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token],
    );

    return $this->client->getResponse()->getStatusCode();
  }

  protected function addToExplore(string $token, string ...$resourceIds): void {
    $this->changeExplore('POST', $token, \array_values($resourceIds));
  }

  protected function removeFromExplore(string $token, string ...$resourceIds): void {
    $this->changeExplore('DELETE', $token, \array_values($resourceIds));
  }

  /**
   * @param list<string> $resourceIds
   */
  private function changeExplore(string $method, string $token, array $resourceIds): void {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    self::assertContains(
      $this->sendJson($method, '/api/feeds/explore/items', $token, ['resourceIds' => $resourceIds]),
      [200, 201, 204],
      'Changing explore failed: ' . (string) $this->client->getResponse()->getContent(),
    );
  }

  protected function requestTag(string $token, string $name, ?string $parentId = null): int {
    return $this->apiRequest(
      'POST',
      '/api/tags',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name, 'parentId' => $parentId], JSON_THROW_ON_ERROR),
    );
  }

  protected function createTag(string $token, string $name, ?string $parentId = null): string {
    $status = $this->requestTag($token, $name, $parentId);
    self::assertSame(201, $status, 'Create tag failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  protected function createCollection(string $token): string {
    $this->client->request(
      'POST',
      '/api/collections',
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => 'functional-collection'], JSON_THROW_ON_ERROR),
    );

    $response = $this->client->getResponse();
    self::assertContains(
      $response->getStatusCode(),
      [200, 201],
      'Create collection failed: ' . (string) $response->getContent(),
    );

    return $this->extractId((string) $response->getContent());
  }

  protected function addImageToCollection(string $token, string $collectionId, string $imageId): void {
    $this->sendJson('POST', \sprintf('/api/feeds/%s/items', $collectionId), $token, ['resourceIds' => [$imageId]]);
  }

  protected function seedCollectionItem(string $collectionId, string $imageId): void {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->getConnection()->executeStatement(
      'INSERT INTO item (uuid, feed_id, root_id, resource_id, position, added_by, added_at)
        SELECT ?, uuid, uuid, ?, ?, user_id, ? FROM resource WHERE uuid = ?',
      [
        ID::generate()->toString(),
        $imageId,
        \sprintf('%.6F', \microtime(true)),
        \gmdate('Y-m-d H:i:s'),
        $collectionId,
      ],
    );
    $entityManager->clear();
  }

  protected function createImageShare(string $token, string $imageId): string {
    $this->apiRequest('POST', \sprintf('/api/media/%s/shares', $imageId), $token);

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  protected function createCollectionShare(string $token, string $collectionId): string {
    $this->client->request(
      'POST',
      \sprintf('/api/collections/%s/shares', $collectionId),
      [],
      [],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'],
      '{}',
    );

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  protected function publishShare(string $token, string $shareId): void {
    $this->apiRequest('PUT', \sprintf('/api/share/%s/publish', $shareId), $token);
  }

  protected function unpublishShare(string $token, string $shareId): void {
    $this->apiRequest('PUT', \sprintf('/api/share/%s/unpublish', $shareId), $token);
  }

  protected function setSharePassword(string $token, string $shareId, string $password): void {
    $this->apiRequest(
      'PUT',
      \sprintf('/api/share/%s/password', $shareId),
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['password' => $password], JSON_THROW_ON_ERROR),
    );
  }

  protected function setShareExpiration(string $token, string $shareId, string $isoDate): void {
    self::assertSame(204, $this->apiRequest(
      'PUT',
      \sprintf('/api/share/%s/expiration', $shareId),
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['expiresAt' => $isoDate], JSON_THROW_ON_ERROR),
    ));
  }

  /**
   * @return array{0: int, 1: array<int, string>}
   */
  protected function unlockShare(string $shareId, string $password): array {
    $this->client->request(
      'POST',
      \sprintf('/api/share/%s/unlock', $shareId),
      [],
      [],
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['password' => $password], JSON_THROW_ON_ERROR),
    );

    $response = $this->client->getResponse();
    $cookies = [];

    foreach ($response->headers->getCookies() as $cookie) {
      $cookies[] = $cookie->getName() . '=' . (string) $cookie->getValue();
    }

    return [$response->getStatusCode(), $cookies];
  }

  /**
   * @param array<int, string> $cookies
   */
  protected function requestWithCookies(string $method, string $path, array $cookies): int {
    $headers = [];

    if ($cookies !== []) {
      $headers['HTTP_COOKIE'] = \implode('; ', $cookies);
    }

    $this->client->request($method, $path, [], [], $headers);

    return $this->client->getResponse()->getStatusCode();
  }

  protected function futureIso(int $offsetSeconds): string {
    return Clock::get()->now()
      ->setTimezone(new \DateTimeZone('UTC'))
      ->modify('+' . $offsetSeconds . ' seconds')
      ->format('Y-m-d\TH:i:s.uP');
  }

  protected function sampleImage(): UploadedFile {
    $temp = \tempnam(\sys_get_temp_dir(), 'slink_functional_') . '.png';

    \file_put_contents($temp, self::uniquePng());

    return new UploadedFile($temp, 'sample.png', 'image/png', null, true);
  }

  private static function uniquePng(): string {
    $width = 2;
    $height = 2;

    $ihdr = \pack('N', $width)
      . \pack('N', $height)
      . \chr(8)
      . \chr(2)
      . \chr(0)
      . \chr(0)
      . \chr(0);

    $raw = '';
    for ($y = 0; $y < $height; $y++) {
      $raw .= \chr(0);
      for ($x = 0; $x < $width * 3; $x++) {
        $raw .= \chr(\random_int(0, 255));
      }
    }

    $compressed = \gzcompress($raw, 9);
    if ($compressed === false) {
      throw new \RuntimeException('Unable to compress test image data.');
    }

    return "\x89PNG\r\n\x1a\n"
      . self::pngChunk('IHDR', $ihdr)
      . self::pngChunk('IDAT', $compressed)
      . self::pngChunk('IEND', '');
  }

  private static function pngChunk(string $type, string $data): string {
    return \pack('N', \strlen($data))
      . $type
      . $data
      . \pack('N', \crc32($type . $data));
  }

  protected function extractId(string $json): string {
    /** @var array<string, mixed> $payload */
    $payload = \json_decode($json, true, 512, JSON_THROW_ON_ERROR) ?: [];

    if (isset($payload['data']) && \is_array($payload['data'])) {
      /** @var array<string, mixed> $payload */
      $payload = $payload['data'];
    }

    foreach (['id', 'shareId', 'collectionId', 'imageId'] as $field) {
      if (isset($payload[$field]) && \is_string($payload[$field])) {
        return $payload[$field];
      }
    }

    return '';
  }
}
