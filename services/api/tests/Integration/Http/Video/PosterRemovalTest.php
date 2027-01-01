<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Media\DrivesMedia;

#[Group('sc-1023')]
final class PosterRemovalTest extends HttpTestCase {
  use DrivesMedia;
  use PostsVideos;

  #[Test]
  #[TestWith(['video'])]
  #[TestWith(['owner'])]
  #[TestWith(['collection'])]
  public function deletionRemovesTheVideoItsPosterAndEveryCachedCopy(string $deleted): void {
    $this->bootParties();
    $id = $this->storedVideo('clip.mp4', $this->ownerToken);
    $this->makePosters();
    $this->succeed('POST', \sprintf('/api/feeds/%s/items', $this->collectionId), $this->ownerToken, ['resourceIds' => [$id]]);
    $this->stores()->cache()->write(Key::parse($id . '-pinned.mp4'), 'variant');
    $this->stores()->cache()->write(Key::parse($id . '-pinned.webp'), 'variant');
    self::assertSame(
      [$id . '-pinned.mp4', $id . '-pinned.webp', $id . '.mp4', $id . '.webp'],
      $this->filesNamedAfter($id),
    );

    match ($deleted) {
      'video' => $this->remove('owner', $id),
      'owner' => $this->succeed('DELETE', '/api/user/' . $this->ownerId, $this->adminToken),
      'collection' => $this->succeed('DELETE', '/api/collections/' . $this->collectionId, $this->ownerToken, ['deleteMedia' => true]),
      default => self::fail('Unknown deletion of ' . $deleted),
    };
    $this->consume('files');

    self::assertSame([], $this->filesNamedAfter($id));
  }

  #[Test]
  #[TestWith(['webp', 'mp4'])]
  #[TestWith(['mp4', 'webp'])]
  public function aFileThatIsAlreadyGoneDoesNotKeepTheOtherOne(string $gone, string $left): void {
    $this->bootParties();
    $id = $this->storedVideo('clip.mp4', $this->ownerToken);
    $this->makePosters();
    self::assertSame([$id . '.mp4', $id . '.webp'], $this->filesNamedAfter($id));
    $this->stores()->media()->delete(Key::parse($id . '.' . $gone));
    self::assertSame([$id . '.' . $left], $this->filesNamedAfter($id));

    $this->remove('owner', $id);
    $this->consume('files');

    self::assertSame([], $this->filesNamedAfter($id));
    self::assertSame(0, $this->queued('files'));
  }
}
