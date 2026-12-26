<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Bookmark;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class BookmarkRoundTripTest extends HttpTestCase {
  private function addBookmark(string $token, string $imageId): int {
    return $this->apiRequest('POST', \sprintf('/api/image/%s/bookmark', $imageId), $token);
  }

  private function removeBookmark(string $token, string $imageId): int {
    return $this->apiRequest('DELETE', \sprintf('/api/image/%s/bookmark', $imageId), $token);
  }

  private function bookmarkStatus(string $token, string $imageId): bool {
    $this->apiRequest('GET', \sprintf('/api/image/%s/bookmark/status', $imageId), $token);

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'Bookmark status failed: ' . (string) $response->getContent());

    /** @var array{isBookmarked?: bool} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['isBookmarked'] ?? false;
  }

  /**
   * @return array<int, string>
   */
  private function listBookmarkedImageIds(string $token): array {
    $this->apiRequest('GET', '/api/bookmarks', $token);

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'List bookmarks failed: ' . (string) $response->getContent());

    /** @var array{data?: array<int, array{resource?: array{id?: string}}>} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    $ids = [];
    foreach ($payload['data'] ?? [] as $item) {
      $imageId = $item['resource']['id'] ?? null;
      if (\is_string($imageId)) {
        $ids[] = $imageId;
      }
    }

    return $ids;
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  private function listBookmarks(string $token): array {
    $this->apiRequest('GET', '/api/bookmarks', $token);

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'List bookmarks failed: ' . (string) $response->getContent());

    /** @var array{data?: array<int, array<string, mixed>>} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'] ?? [];
  }

  private function uploadGuestImage(): string {
    $this->client->request('POST', '/api/upload', [], ['image' => $this->sampleImage()]);

    $response = $this->client->getResponse();
    self::assertContains($response->getStatusCode(), [200, 201], 'Guest upload failed: ' . (string) $response->getContent());

    return $this->extractId((string) $response->getContent());
  }

  private function tagImage(string $token, string $imageId, string $name): string {
    $status = $this->apiRequest(
      'POST',
      '/api/tags',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name], JSON_THROW_ON_ERROR),
    );
    self::assertSame(201, $status, 'Create tag failed: ' . (string) $this->client->getResponse()->getContent());

    $tagId = $this->extractId((string) $this->client->getResponse()->getContent());

    $status = $this->apiRequest('POST', \sprintf('/api/images/%s/tags/%s', $imageId, $tagId), $token);
    self::assertContains($status, [200, 201, 204], 'Tag image failed: ' . (string) $this->client->getResponse()->getContent());

    return $tagId;
  }

  private function seedBookmark(string $userId, string $imageId): void {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    $user = $entityManager->find(UserView::class, $userId);
    $image = $entityManager->find(ImageView::class, $imageId);
    self::assertNotNull($user);
    self::assertNotNull($image);

    $entityManager->persist(new BookmarkView(ID::generate()->toString(), $user, $image->getResource(), DateTime::now()));
    $entityManager->flush();
    $entityManager->clear();
  }

  /**
   * @return array<int, string>
   */
  private function bookmarkedTagIds(string $token, string $imageId): array {
    foreach ($this->listBookmarks($token) as $bookmark) {
      /** @var array{id?: string, tags?: array<int, array{id: string}>} $image */
      $image = $bookmark['resource'];

      if (($image['id'] ?? null) === $imageId) {
        return \array_column($image['tags'] ?? [], 'id');
      }
    }

    self::fail('Bookmarked image missing from /api/bookmarks.');
  }

  #[Test]
  public function bookmarkListingLeavesOutTagsOfImagesOwnedByOthers(): void {
    $this->createUser('bookmark-tag-owner@local.test', 'bookmarktagowner', self::PASSWORD);
    $this->createUser('bookmark-tag-reader@local.test', 'bookmarktagreader', self::PASSWORD);
    $ownerToken = $this->login('bookmarktagowner', self::PASSWORD);
    $nonOwnerToken = $this->login('bookmarktagreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);
    $this->tagImage($ownerToken, $imageId, 'ownertag');

    $this->addBookmark($nonOwnerToken, $imageId);

    self::assertSame([], $this->bookmarkedTagIds($nonOwnerToken, $imageId));
  }

  #[Test]
  public function bookmarkListingKeepsTagsOfOwnImages(): void {
    $ownerId = $this->createUser('bookmark-own-tag@local.test', 'bookmarkowntag', self::PASSWORD);
    $ownerToken = $this->login('bookmarkowntag', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);
    $tagId = $this->tagImage($ownerToken, $imageId, 'owntag');

    $this->seedBookmark($ownerId, $imageId);

    self::assertSame([$tagId], $this->bookmarkedTagIds($ownerToken, $imageId));
  }

  #[Test]
  public function authenticatedUserCanRoundTripBookmark(): void {
    $this->createUser('bookmark-owner@local.test', 'bookmarkowner', self::PASSWORD);
    $this->createUser('bookmark-reader@local.test', 'bookmarkreader', self::PASSWORD);
    $ownerToken = $this->login('bookmarkowner', self::PASSWORD);
    $token = $this->login('bookmarkreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $addStatus = $this->addBookmark($token, $imageId);
    self::assertContains($addStatus, [200, 201], 'Add bookmark should return 200/201.');

    self::assertTrue(
      $this->bookmarkStatus($token, $imageId),
      'Status must report the image as bookmarked after add.',
    );

    self::assertContains(
      $imageId,
      $this->listBookmarkedImageIds($token),
      'Bookmarked image must appear in /api/bookmarks.',
    );

    self::assertContains(
      $this->removeBookmark($token, $imageId),
      [200, 204],
      'Remove bookmark should return 200/204.',
    );

    self::assertFalse(
      $this->bookmarkStatus($token, $imageId),
      'Status must report the image as not bookmarked after remove.',
    );

    self::assertNotContains(
      $imageId,
      $this->listBookmarkedImageIds($token),
      'Removed image must no longer appear in /api/bookmarks.',
    );
  }

  #[Test]
  public function addBookmarkResponseReportsBookmarked(): void {
    $this->createUser('bookmark-payload-owner@local.test', 'bookmarkpayloadowner', self::PASSWORD);
    $this->createUser('bookmark-payload@local.test', 'bookmarkpayload', self::PASSWORD);
    $ownerToken = $this->login('bookmarkpayloadowner', self::PASSWORD);
    $token = $this->login('bookmarkpayload', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $this->addBookmark($token, $imageId);

    /** @var array{isBookmarked?: bool} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    self::assertTrue($payload['isBookmarked'] ?? false, 'Add bookmark response must report isBookmarked=true.');
  }

  #[Test]
  public function bookmarkListingCarriesPublicImageUrl(): void {
    $this->createUser('bookmark-url-owner@local.test', 'bookmarkurlowner', self::PASSWORD);
    $this->createUser('bookmark-url-reader@local.test', 'bookmarkurlreader', self::PASSWORD);
    $ownerToken = $this->login('bookmarkurlowner', self::PASSWORD);
    $nonOwnerToken = $this->login('bookmarkurlreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $this->addBookmark($nonOwnerToken, $imageId);

    $bookmarks = $this->listBookmarks($nonOwnerToken);
    self::assertCount(1, $bookmarks);

    /** @var array<string, mixed> $resource */
    $resource = $bookmarks[0]['resource'];
    /** @var array<string, mixed> $media */
    $media = $resource['media'];

    self::assertArrayNotHasKey('imageId', $bookmarks[0]);
    self::assertArrayNotHasKey('image', $bookmarks[0]);
    self::assertSame($imageId, $resource['id'] ?? null);
    self::assertArrayNotHasKey('available', $resource);
    self::assertSame(\sprintf('/api/image/public/%s.png', $imageId), $media['url'] ?? null, 'Bookmark listing must carry media.url.');
    self::assertArrayHasKey('owner', $resource);
    self::assertArrayHasKey('fileName', $media);
    self::assertArrayHasKey('license', $media);
    self::assertIsInt($resource['bookmarkCount'] ?? null);
    self::assertSame(1, $resource['bookmarkCount']);
    self::assertTrue($resource['isBookmarked'] ?? false);
  }

  #[Test]
  public function bookmarkListingMarksNonPublicImageUnavailable(): void {
    $this->createUser('bookmark-priv-owner@local.test', 'bookmarkprivowner', self::PASSWORD);
    $this->createUser('bookmark-priv-reader@local.test', 'bookmarkprivreader', self::PASSWORD);
    $ownerToken = $this->login('bookmarkprivowner', self::PASSWORD);
    $nonOwnerToken = $this->login('bookmarkprivreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $this->addBookmark($nonOwnerToken, $imageId);
    $this->removeFromExplore($ownerToken, $imageId);

    $bookmarks = $this->listBookmarks($nonOwnerToken);
    self::assertCount(1, $bookmarks);
    self::assertArrayNotHasKey('imageId', $bookmarks[0]);
    self::assertArrayNotHasKey('image', $bookmarks[0]);
    self::assertEquals(['id' => $imageId, 'type' => 'image'], $bookmarks[0]['resource']);
  }

  #[Test]
  public function bookmarkListingCarriesUrlForGuestUploadedImage(): void {
    $this->setAccessSettings(['allowGuestUploads' => true, 'allowUnauthenticatedAccess' => true]);
    $this->createUser('bookmark-guest-reader@local.test', 'bookmarkguestreader', self::PASSWORD);
    $nonOwnerToken = $this->login('bookmarkguestreader', self::PASSWORD);
    $imageId = $this->uploadGuestImage();

    $this->addBookmark($nonOwnerToken, $imageId);

    $bookmarks = $this->listBookmarks($nonOwnerToken);
    self::assertCount(1, $bookmarks);
    self::assertArrayHasKey('resource', $bookmarks[0]);

    /** @var array{owner: array{id?: string}, media: array{url?: string}} $resource */
    $resource = $bookmarks[0]['resource'];

    self::assertArrayNotHasKey('imageId', $bookmarks[0]);
    self::assertArrayNotHasKey('available', $resource);
    self::assertSame(\sprintf('/api/image/public/%s.png', $imageId), $resource['media']['url'] ?? null, 'Bookmark listing must carry media.url for guest uploads.');
    self::assertSame('guest', $resource['owner']['id'] ?? null);
  }

  #[Test]
  public function bookmarkStatusIsNotFoundOnceImageTurnsPrivateForNonOwner(): void {
    $this->createUser('bookmark-status-owner@local.test', 'bookmarkstatusowner', self::PASSWORD);
    $this->createUser('bookmark-status-reader@local.test', 'bookmarkstatusreader', self::PASSWORD);
    $ownerToken = $this->login('bookmarkstatusowner', self::PASSWORD);
    $nonOwnerToken = $this->login('bookmarkstatusreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $this->addBookmark($nonOwnerToken, $imageId);
    self::assertTrue($this->bookmarkStatus($nonOwnerToken, $imageId));

    $this->removeFromExplore($ownerToken, $imageId);

    self::assertSame(
      404,
      $this->apiRequest('GET', \sprintf('/api/image/%s/bookmark/status', $imageId), $nonOwnerToken),
    );
    self::assertFalse($this->bookmarkStatus($ownerToken, $imageId));
  }

  #[Test]
  public function nonOwnerRemovesBookmarkOfImageThatTurnedPrivateWithoutSeeingItsStatus(): void {
    $this->createUser('bookmark-hidden-owner@local.test', 'bookmarkhiddenowner', self::PASSWORD);
    $this->createUser('bookmark-hidden-reader@local.test', 'bookmarkhiddenreader', self::PASSWORD);
    $ownerToken = $this->login('bookmarkhiddenowner', self::PASSWORD);
    $nonOwnerToken = $this->login('bookmarkhiddenreader', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    $this->addBookmark($nonOwnerToken, $imageId);
    $this->removeFromExplore($ownerToken, $imageId);

    self::assertSame(204, $this->removeBookmark($nonOwnerToken, $imageId));
    self::assertSame('', (string) $this->client->getResponse()->getContent());
    self::assertSame([], $this->listBookmarks($nonOwnerToken));
  }

  #[Test]
  public function anonymousCannotAccessBookmarks(): void {
    self::assertSame(401, $this->apiRequest('GET', '/api/bookmarks', null));
  }

  #[Test]
  public function ownerCannotBookmarkOwnImage(): void {
    $this->createUser('bookmark-self@local.test', 'bookmarkself', self::PASSWORD);
    $ownerToken = $this->login('bookmarkself', self::PASSWORD);
    $imageId = $this->uploadImage($ownerToken, true);

    self::assertSame(400, $this->addBookmark($ownerToken, $imageId));
    self::assertSame([], $this->listBookmarkedImageIds($ownerToken));
  }
}
