<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1218')]
final class ShareEmptyFilterTest extends HttpTestCase {
  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('share-empty-filter-owner@local.test', 'shareemptyowner', self::PASSWORD);
    $this->ownerToken = $this->login('shareemptyowner', self::PASSWORD);
  }

  #[Test]
  public function anEmptyTypeListsSharesOfEveryType(): void {
    $image = $this->createImageShare($this->ownerToken, $this->uploadImage($this->ownerToken, false));
    $this->publishShare($this->ownerToken, $image);
    $collection = $this->createCollectionShare($this->ownerToken, $this->createCollection($this->ownerToken));

    self::assertSame(200, $this->apiRequest('GET', '/api/shares?type=', $this->ownerToken));

    /** @var array{data: list<array{shareId: string}>} $payload */
    $payload = $this->responsePayload();

    self::assertEqualsCanonicalizing([$image, $collection], \array_column($payload['data'], 'shareId'));
  }

  #[Test]
  public function anEmptyTypeDoesNotNarrowTheExistsCheck(): void {
    $this->createCollectionShare($this->ownerToken, $this->createCollection($this->ownerToken));

    self::assertSame(200, $this->apiRequest('GET', '/api/shares/exists?type=', $this->ownerToken));
    self::assertSame(['exists' => true], $this->responsePayload());
  }
}
