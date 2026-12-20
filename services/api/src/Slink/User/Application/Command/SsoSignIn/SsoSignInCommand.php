<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoSignIn;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SsoSignInCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    #[Assert\NotBlank]
    private string $code,

    #[Assert\NotBlank]
    private string $state,

    #[Assert\NotBlank]
    #[SerializedName('code_verifier')]
    #[\SensitiveParameter]
    private string $codeVerifier,

    private ?string $iss = null,
  ) {}

  public function getCode(): string {
    return $this->code;
  }

  public function getState(): string {
    return $this->state;
  }

  public function getCodeVerifier(): string {
    return $this->codeVerifier;
  }

  public function getIss(): ?string {
    return $this->iss;
  }
}
