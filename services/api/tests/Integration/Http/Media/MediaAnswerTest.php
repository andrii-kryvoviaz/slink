<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class MediaAnswerTest extends HttpTestCase {
  use DrivesMedia;

  private const string UPLOADED = '{"id":"{image}"}';

  private const string SHARED = <<<'JSON'
    "id":"{image}","type":"image","owner":{"id":"{owner}","displayName":"owneruser"},"isPublic":false,"views":0,"createdAt":{"formattedDate":"then","timestamp":0},"updatedAt":{"formattedDate":"then","timestamp":0},"bookmarkCount":0,"description":"a harbour","media":{"url":"\/api\/media\/{image}.png","fileName":"{image}.png","alt":"","mimeType":"image\/png","width":2,"height":2,"size":{size},"license":{"id":"cc-by","title":"CC BY","name":"Attribution","description":"You may distribute, remix, adapt, and build upon this work, even commercially, as long as you credit the creator.","url":"https:\/\/creativecommons.org\/licenses\/by\/4.0\/","isCreativeCommons":true}},"isBookmarked":false,"collections":[]
    JSON;

  private const string DETAIL = '{' . self::SHARED . ',"supportsResize":true,"supportsFormatConversion":true,"isAnimated":false,"src":"\/api\/media\/{image}.png"}';

  private const string LISTED = '{"meta":{"size":10,"total":1},"data":[{' . self::SHARED . ',"tags":[{"id":"{tag}","name":"attached","path":"#attached","createdAt":{"formattedDate":"then","timestamp":0},"updatedAt":{"formattedDate":"then","timestamp":0},"isRoot":true,"depth":1,"resourceCount":1,"childCount":0}]}]}';

  #[Test]
  public function theAnswersForAnImageKeepTheirExactJson(): void {
    $this->bootParties();
    $this->forget();
    self::assertSame(201, $this->uploadImageWithFields($this->ownerToken, ['description' => 'a harbour', 'tagIds' => [$this->tagId]]));
    $uploaded = $this->failure();
    $image = $this->extractId($uploaded);
    $this->succeed('PATCH', '/api/media/' . $image, $this->ownerToken, ['license' => 'cc-by']);

    self::assertSame($this->filled(self::UPLOADED, $image), $uploaded);
    self::assertSame($this->filled(self::DETAIL, $image), $this->answer('/api/media/' . $image));
    self::assertSame($this->filled(self::LISTED, $image), $this->answer('/api/media?includeTags=1'));
  }

  private function filled(string $json, string $image): string {
    $size = $this->column($image, 'size');
    self::assertIsInt($size);

    return \strtr($json, ['{image}' => $image, '{owner}' => $this->ownerId, '{tag}' => $this->tagId, '{size}' => (string) $size]);
  }

  private function answer(string $path): string {
    $this->succeed('GET', $path, $this->ownerToken);

    return (string) \preg_replace(
      '/"formattedDate":"[^"]+","timestamp":\d+/',
      '"formattedDate":"then","timestamp":0',
      (string) $this->client->getResponse()->getContent(),
    );
  }
}
