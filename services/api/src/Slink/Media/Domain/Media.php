<?php

declare(strict_types=1);

namespace Slink\Media\Domain;

use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Domain\Taggable;
use Slink\Shared\Domain\AbstractAggregateRoot;
use Slink\Shared\Domain\ValueObject\ID;

abstract class Media extends AbstractAggregateRoot implements Commentable, Bookmarkable, Taggable, Shareable {
  protected function __construct(ID $id, protected Resource $resource) {
    parent::__construct($id);
  }

  public function resource(): Resource {
    return $this->resource;
  }
}
