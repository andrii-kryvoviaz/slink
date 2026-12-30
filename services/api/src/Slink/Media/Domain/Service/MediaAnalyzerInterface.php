<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\ValueObject\Kind;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\File\File;

#[AutoconfigureTag]
interface MediaAnalyzerInterface {
  public function analyze(File $file, Format $format): Kind;
}
