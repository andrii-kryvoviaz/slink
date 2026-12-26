<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Notification;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class NotificationReferenceTest extends HttpTestCase {
  use DrivesContracts;

  #[Test]
  public function everyReferenceCarriesTheCardOfItsOwnImage(): void {
    $this->setAccessSettings([]);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $ownerToken = $this->login('owneruser', self::PASSWORD);
    $nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
    $expected = [];

    foreach ([$this->uploadImage($ownerToken, true), $this->uploadImage($ownerToken, true)] as $imageId) {
      self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/bookmark', $imageId), $nonOwnerToken));
      $expected[$imageId] = [
        'id' => $imageId,
        'type' => 'image',
        'fileName' => $imageId . '.png',
        'title' => $imageId . '.png',
        'link' => '/info/' . $imageId,
      ];
    }

    $references = \array_column($this->rows('/api/notifications', $ownerToken), 'reference');

    foreach ($references as $index => $reference) {
      self::assertStringStartsWith(\sprintf('/image/%s.webp?width=80&height=80&crop=1&s=', $reference['id']), $reference['previewUrl']);
      unset($references[$index]['previewUrl']);
    }

    self::assertEquals($expected, \array_column($references, null, 'id'));
  }
}
