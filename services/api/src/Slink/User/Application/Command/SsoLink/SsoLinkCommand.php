<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoLink;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SsoLinkCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    #[Assert\NotBlank]
    #[\SensitiveParameter]
    private string $token,

    #[Assert\NotBlank]
    #[\SensitiveParameter]
    private string $password,
  ) {}

  public function getToken(): string {
    return $this->token;
  }

  public function getPassword(): string {
    return $this->password;
  }
}
