<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\ChangeTags;

use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\Selection;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangeTagsCommand implements BatchCommandInterface {
  /**
   * @param list<string> $ids
   * @param list<string> $add
   * @param list<string> $remove
   */
  public function __construct(
    #[Selection]
    private array $ids,

    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid()])]
    private array $add = [],

    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid()])]
    private array $remove = [],
  ) {
  }

  public function ids(): array {
    return $this->ids;
  }

  /**
   * @return list<string>
   */
  public function add(): array {
    return $this->add;
  }

  /**
   * @return list<string>
   */
  public function remove(): array {
    return $this->remove;
  }
}
