<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoAuthorize;

use Slink\User\Domain\ValueObject\OAuth\OAuthState;

final readonly class SsoAuthorization {
  public function __construct(
    private string $url,
    private OAuthState $state,
  ) {}

  public function getUrl(): string {
    return $this->url;
  }

  public function getState(): OAuthState {
    return $this->state;
  }
}
