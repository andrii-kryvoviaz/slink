<?php

declare(strict_types=1);

namespace Slink\User\Domain\Contracts;

use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationResponse;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;

interface OAuthAdapterInterface {
  public function getAuthorizationUrl(OAuthProviderProfile $provider, AuthorizationRequest $request): string;

  public function exchangeCode(AuthorizationRequest $request, AuthorizationResponse $response): OAuthIdentity;
}
