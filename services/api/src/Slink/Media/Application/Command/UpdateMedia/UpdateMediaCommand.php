<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UpdateMedia;

use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Exception\InvalidLicenseException;
use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateMediaCommand implements CommandInterface {
  use EnvelopedMessage;
  
  public function __construct(
    #[Assert\Length(max: 255)]
    private ?string $description,
    
    private ?string $license = null,

    #[Assert\Length(max: 255)]
    private ?string $alt = null,
  ) {
  }
  
  public function getDescription(): ?string {
    return $this->description;
  }
  
  public function getAlt(): ?string {
    return $this->alt;
  }

  public function hasLicense(): bool {
    return $this->license !== null;
  }
  
  public function getLicense(): ?License {
    if ($this->license === null) {
      return null;
    }

    $license = License::tryFrom($this->license);

    if ($license === null) {
      throw new InvalidLicenseException($this->license);
    }

    return $license;
  }
}