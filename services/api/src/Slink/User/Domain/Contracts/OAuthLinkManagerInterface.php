<?php

declare(strict_types=1);

namespace Slink\User\Domain\Contracts;

use Slink\User\Domain\ValueObject\OAuth\LinkToken;
use Slink\User\Domain\ValueObject\OAuth\PendingLink;

interface OAuthLinkManagerInterface {
  public function store(PendingLink $link): LinkToken;

  public function attempt(#[\SensitiveParameter] LinkToken $token): PendingLink;

  public function forget(#[\SensitiveParameter] LinkToken $token): void;
}
