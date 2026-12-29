<?php

declare(strict_types=1);

namespace Slink\Share\Domain\AccessRule;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 30)]
final readonly class PublishedRule implements ShareAccessRule {
  public function supports(object $subject): bool {
    return $subject instanceof PublicationAware;
  }

  public function allows(PublicationAware $subject): bool {
    return $subject->isPublished();
  }
}
