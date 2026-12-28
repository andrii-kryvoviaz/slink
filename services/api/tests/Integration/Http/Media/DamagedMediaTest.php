<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Tests\Integration\Http\HttpTestCase;

final class DamagedMediaTest extends HttpTestCase {
  #[Test]
  #[TestWith(['/api/media'])]
  #[TestWith(['/api/media/%s'])]
  public function aDamagedKindIsAServerFaultAndIsLogged(string $path): void {
    $this->createUser('damaged-owner@local.test', 'damagedowner', self::PASSWORD);
    $token = $this->login('damagedowner', self::PASSWORD);
    $id = $this->uploadImage($token, false);
    $logger = static::getContainer()->get('logger');
    self::assertInstanceOf(Logger::class, $logger);
    $logs = new TestHandler();
    $logger->pushHandler($logs);
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->getConnection()->executeStatement('UPDATE media SET kind = ? WHERE uuid = ?', ['{"type":"hologram"}', $id]);
    $entityManager->clear();

    $status = $this->apiRequest('GET', \sprintf($path, $id), $token);

    self::assertSame(500, $status);
    self::assertTrue($logs->hasErrorThatContains('The media kind {"type":"hologram"} has no known type.'));
  }

  #[Test]
  public function anImageWhoseStoredFileIsEmptyStillAnswersItsDetails(): void {
    $token = $this->actor('owner');
    $id = $this->uploadImage($token, false);
    /** @var StorageInterface $storage */
    $storage = static::getContainer()->get(StorageInterface::class);
    $storage->images()->write(Key::parse($id . '.png'), '');

    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $token), (string) $this->client->getResponse()->getContent());
    self::assertFalse($this->responsePayload()['isAnimated'] ?? null);
  }
}
