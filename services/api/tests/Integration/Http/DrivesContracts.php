<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

trait DrivesContracts {
  protected const string UNKNOWN_ID = '5c2d7e19-83a4-4f60-b1d2-7a9e4c06f312';

  /**
   * @return array<string, mixed>
   */
  private function read(string $path, ?string $token = null): array {
    self::assertSame(200, $this->sendJson('GET', $path, $token), (string) $this->client->getResponse()->getContent());

    return $this->responsePayload();
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function rows(string $path, ?string $token = null): array {
    /** @var list<array<string, mixed>> $rows */
    $rows = $this->read($path, $token)['data'];

    return $rows;
  }
}
