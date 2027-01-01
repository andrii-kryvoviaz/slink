<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Media\Domain\Format\Convertible;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\FormatBehaviour;
use Slink\Media\Domain\Format\Mime;
use Slink\Media\Domain\Format\Resizable;
use Slink\Media\Domain\Format\Sanitizable;
use Slink\Media\Domain\Format\Setting;
use Slink\Media\Domain\Format\Strippable;
use Slink\Resource\Domain\Enum\ResourceType;

#[Setting('media.allowedVideoFormats')]
enum VideoFormat: string implements Format {
  use FormatBehaviour;

  #[Mime('video/mp4')]
  #[Resizable, Strippable, Convertible, Sanitizable]
  case MP4 = 'mp4';

  public function type(): ResourceType {
    return ResourceType::Video;
  }
}
