<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoAuthorize;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SsoAuthorizeCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    #[Assert\NotBlank]
    private string $provider,

    #[Assert\NotBlank]
    #[SerializedName('code_challenge')]
    private string $codeChallenge,
  ) {}

  public function getProvider(): string {
    return $this->provider;
  }

  public function getCodeChallenge(): string {
    return $this->codeChallenge;
  }
}
