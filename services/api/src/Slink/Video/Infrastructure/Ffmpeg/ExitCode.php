<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

enum ExitCode: int {
  case Quota = 134;
  case Full = 228;
  case Memory = 244;
  case Transfer = 251;
}
