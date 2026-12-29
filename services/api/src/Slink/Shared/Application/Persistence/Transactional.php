<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Persistence;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Transactional {
}
