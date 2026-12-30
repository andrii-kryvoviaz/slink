<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Slink\Resource\Domain\Enum\ResourceType;

#[Setting('media.allowedVideoFormats')]
enum VideoFormat: string implements Format {
  use FormatBehaviour;

  #[Mime('video/mp4', 'video/x-m4v')]
  #[Alias('m4v')]
  #[Strippable]
  case MP4 = 'mp4';

  #[Mime('video/webm')]
  #[Strippable]
  case WebM = 'webm';

  #[Mime('video/quicktime')]
  #[Strippable]
  case MOV = 'mov';

  #[Mime('video/x-matroska', 'video/matroska')]
  #[Strippable]
  case MKV = 'mkv';

  public function type(): ResourceType {
    return ResourceType::Video;
  }
}
