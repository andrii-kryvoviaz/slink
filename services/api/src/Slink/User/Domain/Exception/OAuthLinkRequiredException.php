<?php

declare(strict_types=1);

namespace Slink\User\Domain\Exception;

use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\LinkToken;

final class OAuthLinkRequiredException extends \LogicException {
  public function __construct(
    #[\SensitiveParameter]
    private readonly LinkToken $token,

    #[\SensitiveParameter]
    private readonly Email $email,
  ) {
    parent::__construct('Confirm the existing account before linking it.');
  }

  public function getToken(): LinkToken {
    return $this->token;
  }

  public function getEmail(): Email {
    return $this->email;
  }
}
