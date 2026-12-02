<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Collection\Infrastructure\ReadModel;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Doctrine\UuidType;
use Slink\Collection\Infrastructure\ReadModel\Repository\CollectionItemRepository;

final class CollectionArchiveRepositoryTest extends TestCase {
  #[Test]
  public function itReturnsOnlyOwnerImagesInPositionOrder(): void {
    if (!Type::hasType('uuid')) {
      Type::addType('uuid', UuidType::class);
    }
    $config = ORMSetup::createAttributeMetadataConfiguration([dirname(__DIR__, 6) . '/src'], true);
    $config->enableNativeLazyObjects(true);
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
    $em = new EntityManager($connection, $config);
    $registry = $this->createStub(ManagerRegistry::class);
    $registry->method('getManagerForClass')->willReturn($em);
    $repository = new CollectionItemRepository($registry);

    $connection->executeStatement('CREATE TABLE collection (uuid VARCHAR(36), user_id VARCHAR(36))');
    $connection->executeStatement('CREATE TABLE collection_item (uuid VARCHAR(36), collection_id VARCHAR(36), itemId VARCHAR(36), itemType VARCHAR(32), position REAL)');
    $connection->executeStatement('CREATE TABLE image (uuid VARCHAR(36), user_id VARCHAR(36), fileName VARCHAR(255))');
    $owner = '11111111-1111-4111-8111-111111111111';
    $other = '22222222-2222-4222-8222-222222222222';
    $collection = '33333333-3333-4333-8333-333333333333';
    $connection->insert('collection', ['uuid' => $collection, 'user_id' => $owner]);
    $images = [
      ['44444444-4444-4444-8444-444444444444', $owner, 'second.jpg', 'image', 2],
      ['55555555-5555-4555-8555-555555555555', $other, 'foreign.jpg', 'image', 0],
      ['66666666-6666-4666-8666-666666666666', $owner, 'first.jpg', 'image', 1],
      ['77777777-7777-4777-8777-777777777777', $owner, 'video.jpg', 'video', 3],
    ];
    foreach ($images as [$id, $user, $file, $type, $position]) {
      $connection->insert('image', ['uuid' => $id, 'user_id' => $user, 'fileName' => $file]);
      $connection->insert('collection_item', ['uuid' => $id, 'collection_id' => $collection, 'itemId' => $id, 'itemType' => $type, 'position' => $position]);
    }
    $connection->insert('collection_item', [
      'uuid' => '88888888-8888-4888-8888-888888888888',
      'collection_id' => $collection,
      'itemId' => '99999999-9999-4999-8999-999999999999',
      'itemType' => 'image',
      'position' => 4,
    ]);

    self::assertSame(['first.jpg', 'second.jpg'], iterator_to_array($repository->getOwnedImageFileNames($collection), false));
  }
}
