<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Notification;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

final class GetNotificationsPreviewTest extends HttpTestCase {
  use ImageFormatFixtures;

  private string $ownerToken = '';

  private string $commenterToken = '';

  private string $imageId = '';

  private function seedReplies(): void {
    $this->createUser('preview-owner@local.test', 'previewowner', self::PASSWORD);
    $this->createUser('preview-commenter@local.test', 'previewcommenter', self::PASSWORD);
    $this->ownerToken = $this->login('previewowner', self::PASSWORD);
    $this->commenterToken = $this->login('previewcommenter', self::PASSWORD);
    $this->imageId = $this->uploadPhoto();

    $commentId = $this->postComment($this->commenterToken, $this->imageId, 'commenter words');
    $this->postComment($this->ownerToken, $this->imageId, 'owner reply', $commentId);
  }

  private function uploadPhoto(): string {
    $this->client->request(
      'POST',
      '/api/upload',
      ['isPublic' => 'true'],
      ['image' => $this->uploadedImage('jpeg', $this->imageBytes('jpeg', 400, 300))],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );
    $content = (string) $this->client->getResponse()->getContent();
    self::assertSame(201, $this->client->getResponse()->getStatusCode(), $content);

    return $this->extractId($content);
  }

  /**
   * @return array{id: string, fileName: string, previewUrl: string|null}
   */
  private function fetchReference(string $type, string $token): array {
    $status = $this->apiRequest('GET', '/api/notifications?type=' . $type, $token);
    self::assertSame(200, $status, 'Fetch notifications failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{data: list<array{reference: array{id: string, fileName: string, previewUrl: string|null}}>} $payload */
    $payload = $this->responsePayload();
    self::assertCount(1, $payload['data']);

    $reference = $payload['data'][0]['reference'];
    self::assertSame(['id', 'type', 'fileName', 'title', 'link', 'previewUrl'], \array_keys($reference));
    self::assertSame($this->imageId, $reference['id']);

    return $reference;
  }

  private function views(): int {
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/image/%s/detail', $this->imageId), $this->ownerToken));

    return $this->responsePayload()['data']['views'];
  }

  private function hideImage(): void {
    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $this->imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['isPublic' => false], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], 'Update image failed: ' . (string) $this->client->getResponse()->getContent());
  }

  #[Test]
  public function ownerGetsASignedThumbnail(): void {
    $this->seedReplies();

    $previewUrl = $this->fetchReference('comment', $this->ownerToken)['previewUrl'];

    self::assertIsString($previewUrl);
    self::assertStringStartsWith(\sprintf('/image/%s.webp?width=80&height=80&crop=1&s=', $this->imageId), $previewUrl);
    self::assertSame(200, $this->apiRequest('GET', '/api' . $previewUrl, $this->ownerToken));
    self::assertSame('image/webp', $this->client->getResponse()->headers->get('Content-Type'));
  }

  #[Test]
  public function commenterGetsASmallThumbnailThatIsNotCountedAsAView(): void {
    $this->seedReplies();

    $previewUrl = $this->fetchReference('comment_reply', $this->commenterToken)['previewUrl'];

    self::assertIsString($previewUrl);
    self::assertSame(200, $this->apiRequest('GET', $previewUrl, $this->commenterToken));

    $thumbnail = VipsImage::newFromBuffer((string) $this->client->getResponse()->getContent());
    self::assertSame(['views' => 0, 'width' => 80, 'height' => 80], [
      'views' => $this->views(),
      'width' => $thumbnail->width,
      'height' => $thumbnail->height,
    ]);
  }

  #[Test]
  public function commenterGetsNoPreviewOnceTheImageIsHidden(): void {
    $this->seedReplies();
    $previewUrl = (string) $this->fetchReference('comment_reply', $this->commenterToken)['previewUrl'];
    $this->hideImage();

    self::assertNull($this->fetchReference('comment_reply', $this->commenterToken)['previewUrl']);
    self::assertSame(404, $this->apiRequest('GET', $previewUrl, $this->commenterToken));
  }
}
