<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1215')]
final class ResourceDriftTest extends KernelTestCase {
  use MigratesFromBaseline;

  #[Test]
  public function theMappingAsksForNoRebuildOfTheResourceAndCollectionTables(): void {
    $this->start(Baseline::empty());
    $this->migrate();

    $manager = static::getContainer()->get('doctrine.orm.read_model_entity_manager');
    self::assertInstanceOf(EntityManagerInterface::class, $manager);
    $statements = new SchemaTool($manager)->getUpdateSchemaSql($manager->getMetadataFactory()->getAllMetadata());

    self::assertSame([], \array_values(\preg_grep('/^(DROP|CREATE) TABLE "?(resource|collection)"?( |$)/', $statements) ?: []));
  }
}
