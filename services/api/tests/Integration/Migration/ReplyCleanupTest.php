<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-2140')]
final class ReplyCleanupTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string OTHER_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string COMMENT = '60000000-0000-4000-8000-000000000001';
  private const string REPLY = '60000000-0000-4000-8000-000000000002';

  #[Test]
  public function anImageCanBeDeletedWhenAReplyOnAnotherImageReferencedItsComment(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedImage($legacy, self::IMAGE, self::OWNER);
    $this->seedImage($legacy, self::OTHER_IMAGE, self::OWNER);
    $this->seedComment($legacy, self::COMMENT, self::IMAGE, self::OWNER);
    $this->seedComment($legacy, self::REPLY, self::OTHER_IMAGE, self::OWNER, self::COMMENT);

    $head = $this->migrate();
    $head->delete('resource', ['uuid' => self::IMAGE]);

    self::assertSame(
      [['uuid' => self::REPLY, 'referenced_comment_id' => null]],
      $head->fetchAllAssociative('SELECT uuid, referenced_comment_id FROM comment'),
    );
  }
}
