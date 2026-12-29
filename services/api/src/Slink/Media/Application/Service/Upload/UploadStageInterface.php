<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('slink.media.upload_stage')]
interface UploadStageInterface {
  public function appliesTo(UploadContext $context): bool;

  public function process(UploadContext $context): UploadContext;
}
