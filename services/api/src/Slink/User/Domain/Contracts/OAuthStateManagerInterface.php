<?php

declare(strict_types=1);

namespace Slink\User\Domain\Contracts;

use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\OAuthState;

interface OAuthStateManagerInterface {
  public function store(OAuthContext $context): void;

  public function consume(OAuthState $state): OAuthContext;
}
