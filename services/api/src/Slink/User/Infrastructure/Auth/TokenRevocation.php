<?php

declare(strict_types=1);

namespace Slink\User\Infrastructure\Auth;

use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Authenticator\Token\JWTPostAuthenticationToken;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Service\TokenRevocationInterface;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final readonly class TokenRevocation implements TokenRevocationInterface {

  public function __construct(
    private UserRepositoryInterface $userRepository,
    private TokenStorageInterface $tokenStorage,
    private JWTTokenManagerInterface $jwtManager,
  ) {
  }

  #[\Override]
  public function version(string $uuid): int {
    return $this->userRepository->findTokenVersion(ID::fromString($uuid)) ?? 0;
  }

  #[\Override]
  public function isRevoked(string $uuid, mixed $version): bool {
    $current = $this->userRepository->findTokenVersion(ID::fromString($uuid));

    return $current === null || $current !== $version;
  }

  #[\Override]
  public function isSessionRevoked(): bool {
    $token = $this->tokenStorage->getToken();

    if (!$token instanceof JWTPostAuthenticationToken) {
      return false;
    }

    try {
      return $this->jwtManager->decode($token) === false;
    } catch (JWTDecodeFailureException) {
      return true;
    }
  }
}
