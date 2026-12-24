<?php

declare(strict_types=1);

namespace Slink\User\Infrastructure\EventListener;

use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Slink\User\Application\Service\TokenRevocationInterface;
use Slink\User\Infrastructure\Auth\JwtAuthProvider;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class JWTDecodedListener {
  
  public function __construct(
    private TokenRevocationInterface $revocation
  ) {}
  
  #[AsEventListener(event: 'lexik_jwt_authentication.on_jwt_decoded')]
  public function onTokenDecoded(JWTDecodedEvent $event): void
  {
    ['uuid' => $uuid, JwtAuthProvider::VERSION_CLAIM => $version] = $event->getPayload() + [JwtAuthProvider::VERSION_CLAIM => null];

    if ($this->revocation->isRevoked($uuid, $version)) {
      $event->markAsInvalid();
    }
  }
}