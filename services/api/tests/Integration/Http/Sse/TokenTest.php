<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Sse;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
#[Group('sc-1713')]
final class TokenTest extends HttpTestCase {
  private const array CLOSED = [
    'allowUnauthenticatedAccess' => false,
    'requireAuthForMediaShares' => true,
    'requireAuthForCollectionShares' => true,
  ];

  /**
   * @param string|array<mixed> $topic
   */
  private function requestToken(string|array $topic, ?string $token = null): int {
    return $this->apiRequest('GET', '/api/sse/token?' . \http_build_query(['topic' => $topic]), $token);
  }

  private function posterTopic(): string {
    return \sprintf('posters/%s', ID::generate());
  }

  private function commentTopic(string $imageId): string {
    return \sprintf('comments/resource/%s', $imageId);
  }

  /**
   * @return array<string, mixed>
   */
  private function claims(): array {
    $token = $this->responsePayload()['token'] ?? null;
    self::assertIsString($token);

    /** @var array<string, mixed> $claims */
    $claims = \json_decode(
      (string) \base64_decode(\strtr(\explode('.', $token)[1] ?? '', '-_', '+/')),
      true,
      512,
      JSON_THROW_ON_ERROR,
    );

    return $claims;
  }

  /**
   * @return list<string>
   */
  private function subscribedTopics(): array {
    /** @var list<array{actions: list<string>, topics: list<array{match: string}>}> $details */
    $details = $this->claims()['authorization_details'] ?? [];

    $topics = [];
    foreach ($details as $detail) {
      if (!\in_array('subscribe', $detail['actions'], true)) {
        continue;
      }
      foreach ($detail['topics'] as $topic) {
        $topics[] = $topic['match'];
      }
    }

    return $topics;
  }

  private function signIn(string $username): string {
    $this->createUser(\sprintf('%s@local.test', $username), $username, self::PASSWORD);

    return $this->login($username, self::PASSWORD);
  }

  /**
   * @return array{0: string, 1: string}
   */
  private function privateImageInPublishedCollection(string $ownerToken): array {
    $imageId = $this->uploadImage($ownerToken, false);
    $collectionId = $this->createCollection($ownerToken);
    $this->addImageToCollection($ownerToken, $collectionId, $imageId);
    $shareId = $this->createCollectionShare($ownerToken, $collectionId);
    $this->publishShare($ownerToken, $shareId);

    return [$imageId, $shareId];
  }

  #[Test]
  public function signedInViewerGetsFeedTokenWhenGuestsAreDisabled(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);
    $token = $this->signIn('feedviewer');

    self::assertSame(200, $this->requestToken('feeds/explore', $token));
    self::assertSame(['feeds/explore'], $this->subscribedTopics());
  }

  #[Test]
  public function anonymousViewerGetsFeedTokenWhenGuestsAreAllowed(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);

    self::assertSame(200, $this->requestToken('feeds/explore'));
    self::assertSame(['feeds/explore'], $this->subscribedTopics());
  }

  #[Test]
  public function anonymousViewerIsDeniedFeedTokenWhenGuestsAreDisabled(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

    self::assertSame(401, $this->requestToken('feeds/explore'));
  }

  #[Test]
  public function ownerGetsCommentTokenOnOwnPrivateImage(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $imageId = $this->uploadImage($ownerToken, false);

    self::assertSame(200, $this->requestToken($this->commentTopic($imageId), $ownerToken));
    self::assertSame([$this->commentTopic($imageId)], $this->subscribedTopics());
  }

  #[Test]
  public function anonymousGetsCommentTokenOnPublicImageWhenGuestsAreAllowed(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $ownerToken = $this->signIn('owneruser');
    $imageId = $this->uploadImage($ownerToken, true);

    self::assertSame(200, $this->requestToken($this->commentTopic($imageId)));
    self::assertSame([$this->commentTopic($imageId)], $this->subscribedTopics());
  }

  #[Test]
  public function anonymousIsDeniedCommentTokenOnPublicImageWhenGuestsAreDisabled(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);
    $ownerToken = $this->signIn('owneruser');
    $imageId = $this->uploadImage($ownerToken, true);

    self::assertSame(401, $this->requestToken($this->commentTopic($imageId)));
  }

  #[Test]
  public function nonOwnerGetsCommentTokenOnPublicImage(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $nonOwnerToken = $this->signIn('nonowneruser');
    $imageId = $this->uploadImage($ownerToken, true);

    self::assertSame(200, $this->requestToken($this->commentTopic($imageId), $nonOwnerToken));
  }

  #[Test]
  public function nonOwnerGetsCommentTokenOnPrivateImageInPublishedCollection(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $nonOwnerToken = $this->signIn('nonowneruser');
    [$imageId] = $this->privateImageInPublishedCollection($ownerToken);

    self::assertSame(200, $this->requestToken($this->commentTopic($imageId), $nonOwnerToken));
    self::assertSame([$this->commentTopic($imageId)], $this->subscribedTopics());
  }

  #[Test]
  public function anonymousGetsCommentTokenOnSharedCollectionWhenAuthIsNotRequired(): void {
    $this->setAccessSettings(['requireAuthForCollectionShares' => false]);
    $ownerToken = $this->signIn('owneruser');
    [$imageId] = $this->privateImageInPublishedCollection($ownerToken);

    self::assertSame(200, $this->requestToken($this->commentTopic($imageId)));
  }

  #[Test]
  public function anonymousIsDeniedCommentTokenOnSharedCollectionWhenAuthIsRequired(): void {
    $this->setAccessSettings(['requireAuthForCollectionShares' => true]);
    $ownerToken = $this->signIn('owneruser');
    [$imageId] = $this->privateImageInPublishedCollection($ownerToken);

    self::assertSame(401, $this->requestToken($this->commentTopic($imageId)));
  }

  #[Test]
  public function nonOwnerIsDeniedCommentTokenWhenCollectionShareIsUnpublished(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $nonOwnerToken = $this->signIn('nonowneruser');
    [$imageId, $shareId] = $this->privateImageInPublishedCollection($ownerToken);
    $this->unpublishShare($ownerToken, $shareId);

    self::assertSame(403, $this->requestToken($this->commentTopic($imageId), $nonOwnerToken));
  }

  #[Test]
  public function nonOwnerIsDeniedCommentTokenOnPrivateImage(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $nonOwnerToken = $this->signIn('nonowneruser');
    $imageId = $this->uploadImage($ownerToken, false);

    self::assertSame(403, $this->requestToken($this->commentTopic($imageId), $nonOwnerToken));
  }

  #[Test]
  public function aCommentTokenForAnUnknownResourceIsDenied(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');

    self::assertSame(403, $this->requestToken($this->commentTopic(ID::generate()->toString()), $ownerToken));
  }

  #[Test]
  public function ownerIsDeniedTheRetiredImageCommentTopic(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $imageId = $this->uploadImage($ownerToken, false);

    self::assertSame(403, $this->requestToken(\sprintf('comments/image/%s', $imageId), $ownerToken));
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function unknownTopics(): iterable {
    yield 'wildcard' => ['*'];
    yield 'foreign topic' => ['notifications/user/0b6e4f0a-1a6f-4f3c-9d5e-2f4f1c9c1e11'];
    yield 'comment topic without image id' => ['comments/resource/'];
    yield 'comment topic with malformed image id' => ['comments/resource/not-an-id'];
    yield 'explore topic with suffix' => ['feeds/explore/extra'];
    yield 'feed topic of a collection' => ['feeds/0b6e4f0a-1a6f-4f3c-9d5e-2f4f1c9c1e11'];
    yield 'feed topic without a feed' => ['feeds/'];
    yield 'retired explore topic' => ['public-feed'];
    yield 'poster topic without a video' => ['posters/'];
    yield 'poster topic with malformed video id' => ['posters/not-an-id'];
    yield 'poster topic with suffix' => ['posters/0b6e4f0a-1a6f-4f3c-9d5e-2f4f1c9c1e11/extra'];
  }

  #[Test]
  #[DataProvider('unknownTopics')]
  public function signedInViewerIsDeniedUnknownTopic(string $topic): void {
    $this->setAccessSettings([]);
    $token = $this->signIn('viewer');

    self::assertSame(403, $this->requestToken($topic, $token));
  }

  /**
   * @param array<string, bool> $open
   */
  #[Test]
  #[TestWith([['allowUnauthenticatedAccess' => true]])]
  #[TestWith([['requireAuthForMediaShares' => false]])]
  #[TestWith([['requireAuthForCollectionShares' => false]])]
  public function aGuestGetsAPosterTokenWhenOneWayToSeeAVideoIsOpen(array $open): void {
    $this->setAccessSettings([...self::CLOSED, ...$open]);
    $topic = $this->posterTopic();

    self::assertSame(200, $this->requestToken($topic));
    self::assertSame([$topic], $this->subscribedTopics());
  }

  #[Test]
  public function onlyASignedInViewerGetsAPosterTokenWhenGuestsSeeNothing(): void {
    $this->setAccessSettings(self::CLOSED);
    $token = $this->signIn('viewer');
    $topic = $this->posterTopic();

    self::assertSame(401, $this->requestToken($topic));
    self::assertSame(200, $this->requestToken($topic, $token));
    self::assertSame([$topic], $this->subscribedTopics());
  }

  #[Test]
  public function oneTokenGrantsTopicsOfDifferentKinds(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $topics = [$this->posterTopic(), 'feeds/explore', $this->commentTopic($this->uploadImage($ownerToken, false)), $this->posterTopic()];

    self::assertSame(200, $this->requestToken($topics, $ownerToken));
    self::assertSame($topics, $this->subscribedTopics());
    self::assertCount(1, (array) ($this->claims()['authorization_details'] ?? []));
  }

  #[Test]
  public function oneRefusedTopicRefusesTheRequest(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $nonOwnerToken = $this->signIn('nonowneruser');
    $private = $this->commentTopic($this->uploadImage($ownerToken, false));

    self::assertSame(403, $this->requestToken([$this->posterTopic(), $private], $nonOwnerToken));
    self::assertSame(403, $this->requestToken([$this->posterTopic(), 'posters/not-an-id'], $nonOwnerToken));
    self::assertSame(403, $this->requestToken([], $nonOwnerToken));
  }

  #[Test]
  public function aTokenGrantsAtMostAHundredTopics(): void {
    $this->setAccessSettings([]);
    $topics = \array_map(fn (): string => $this->posterTopic(), \range(1, 100));

    self::assertSame(200, $this->requestToken($topics));
    self::assertSame($topics, $this->subscribedTopics());
    self::assertSame(400, $this->requestToken([...$topics, $this->posterTopic()]));
  }

  #[Test]
  public function aTopicThatIsNoTextIsABadRequest(): void {
    $this->setAccessSettings([]);

    self::assertSame(400, $this->requestToken([['nested' => $this->posterTopic()]]));
  }

  #[Test]
  public function tokenGrantsSubscribeToExactlyTheRequestedTopicForTheHub(): void {
    $this->setAccessSettings([]);
    $ownerToken = $this->signIn('owneruser');
    $imageId = $this->uploadImage($ownerToken, false);
    self::assertSame(200, $this->requestToken($this->commentTopic($imageId), $ownerToken));

    $claims = $this->claims();
    self::assertSame(['https://mercure.slink.example'], (array) ($claims['aud'] ?? []));
    self::assertSame('slink', $claims['iss'] ?? null);
    self::assertSame('slink', $claims['sub'] ?? null);
    self::assertSame('slink', $claims['client_id'] ?? null);
    self::assertIsNumeric($claims['exp'] ?? null);
    self::assertGreaterThan(\time(), (int) $claims['exp']);
    self::assertSame([[
      'type' => 'https://mercure.rocks/authorization-detail',
      'actions' => ['subscribe'],
      'topics' => [['match' => $this->commentTopic($imageId)]],
    ]], $claims['authorization_details'] ?? null);
  }
}
