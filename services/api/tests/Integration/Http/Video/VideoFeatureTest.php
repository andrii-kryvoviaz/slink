<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\VideoFixtures;

#[Group('sc-1022')]
final class VideoFeatureTest extends HttpTestCase {
  use DrivesFeeds;
  use ReadsAnswers;
  use VideoFixtures;

  #[Test]
  public function anUploadedVideoIsCommentedOnBookmarkedAndTagged(): void {
    $owner = $this->actor('owner');
    $nonOwner = $this->actor('nonOwner');
    $video = '/api/media/' . $this->uploadVideo($owner, $this->uploadedVideo('clip.webm', 'video/webm'), ['isPublic' => '1']);
    $tag = $this->createTag($owner, 'clips');

    self::assertSame(201, $this->sendJson('POST', $video . '/comments', $owner, ['content' => 'a clip']), $this->answer());
    self::assertSame(201, $this->sendJson('POST', $video . '/bookmark', $nonOwner), $this->answer());
    self::assertContains($this->sendJson('POST', $video . '/tags/' . $tag, $owner), [200, 201, 204], $this->answer());

    self::assertSame(200, $this->sendJson('GET', $video . '/comments', $owner), $this->answer());
    self::assertSame(['a clip'], \array_column((array) $this->responsePayload()['data'], 'text'));
  }
}
