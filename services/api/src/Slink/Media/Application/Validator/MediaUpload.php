<?php

declare(strict_types=1);

namespace Slink\Media\Application\Validator;

use Symfony\Component\Validator\Constraints\File;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class MediaUpload extends File {
}
