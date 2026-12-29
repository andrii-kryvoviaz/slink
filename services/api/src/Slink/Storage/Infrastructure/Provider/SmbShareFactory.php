<?php

declare(strict_types=1);

namespace Slink\Storage\Infrastructure\Provider;

use Icewind\SMB\BasicAuth;
use Icewind\SMB\IShare;
use Icewind\SMB\ServerFactory;
use Slink\Settings\Domain\ValueObject\Storage\SmbStorageSettings;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(SmbShareFactoryInterface::class)]
final readonly class SmbShareFactory implements SmbShareFactoryInterface {
  #[\Override]
  public function create(SmbStorageSettings $settings): IShare {
    $basicAuth = new BasicAuth(
      username: $settings->getUsername(),
      workgroup: $settings->getWorkgroup(),
      password: $settings->getPassword()
    );

    $server = new ServerFactory()->createServer($settings->getHost(), $basicAuth);

    return $server->getShare($settings->getShare());
  }
}
