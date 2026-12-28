<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Domain\ValueObject\ID;

trait AsksFeedAccess {
  private function feed(string $feedId): Feed {
    $this->forgetLoadedRows();

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $feed = $entityManager->find(Feed::class, ID::fromString($feedId));
    self::assertNotNull($feed, 'The feed cannot be loaded.');

    return $feed;
  }

  private function feedContext(string $feedId, ?Resource $resource): FeedAccessContext {
    return new FeedAccessContext($this->feed($feedId), $resource);
  }

  private function allows(string $actor, FeedAccess $case, FeedAccessContext $context): bool {
    return $this->decide($actor, $case, $context);
  }
}
