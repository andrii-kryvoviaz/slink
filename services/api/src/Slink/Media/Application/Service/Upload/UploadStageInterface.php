<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload;

use Slink\Resource\Domain\Enum\ResourceType;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('slink.media.upload_stage')]
interface UploadStageInterface {
  public function appliesTo(ResourceType $type): bool;

  public function process(UploadContext $context): UploadContext;
}
