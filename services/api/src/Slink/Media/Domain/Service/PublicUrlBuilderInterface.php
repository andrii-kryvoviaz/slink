<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

interface PublicUrlBuilderInterface {
  public function build(string $mediaId, string $fileName): string;

  public function thumbnail(string $mediaId): string;
}
