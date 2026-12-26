<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;

final class FeedAccessDeniedException extends ForbiddenException {
}
