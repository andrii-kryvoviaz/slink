<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1216')]
final class ShareListQueryCountTest extends HttpTestCase {
  #[Test]
  public function theImagesOfASharePageAreLookedUpOnce(): void {
    $this->createUser('shares-owner@local.test', 'sharesowner', self::PASSWORD);
    $token = $this->login('sharesowner', self::PASSWORD);
    $this->publishShare($token, $this->createImageShare($token, $this->uploadImage($token, false)));

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $entityManager->clear();
    $holder->reset();

    self::assertSame(200, $this->apiRequest('GET', '/api/shares', $token));

    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];
    $lookups = \array_filter(
      $queries,
      static fn(array $query): bool => \preg_match('/^SELECT [^(]+ FROM "image" /', $query['sql']) === 1,
    );

    self::assertCount(1, $lookups);
  }
}
