<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

trait ReadsAnswers {
  private function answer(): string {
    return (string) $this->client->getResponse()->getContent();
  }

  private function message(): string {
    /** @var array{error?: array{message?: string, violations?: list<array{message: string}>}} $payload */
    $payload = $this->responsePayload();

    return $payload['error']['violations'][0]['message'] ?? $payload['error']['message'] ?? '';
  }
}
