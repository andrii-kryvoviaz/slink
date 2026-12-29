<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Migration\Baseline;
use Tests\Integration\Migration\MigratesFromBaseline;
use Tests\Integration\Migration\SeedsRows;

#[Group('sc-2140')]
final class OrphanReportBootTest extends HttpTestCase {
  use MigratesFromBaseline;
  use RunsBootCommand;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string TAG = '30000000-0000-4000-8000-000000000001';
  private const string STRAY_TAG = '30000000-0000-4000-8000-000000000002';
  private const string COMMENT = '60000000-0000-4000-8000-000000000001';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  #[Test]
  public function theBootOutputTellsHowManyOrphanRowsWereCleanedPerTable(): void {
    $legacy = $this->start(Baseline::version(Version20261128000000::class));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedTag($legacy, self::TAG, self::MISSING);
    $this->seedTag($legacy, self::STRAY_TAG, self::OWNER, self::MISSING);
    $this->seedComment($legacy, self::COMMENT, self::MISSING, self::OWNER);

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    self::assertMatchesRegularExpression('/orphan rows cleaned: .*\btag 2\b.*\bcomment 1\b.*\bshort_url 0\b/', $output);
  }
}
