<?php

declare(strict_types=1);

namespace Slink\Comment\Infrastructure\EventStore\Upcaster;

use Slink\Comment\Domain\Event\CommentWasCreated;
use Slink\Comment\Domain\Event\CommentWasEdited;
use Slink\Shared\Infrastructure\Persistence\EventStore\AbstractUpcaster;

final class CommentTextUpcaster extends AbstractUpcaster {
  public function upcast(array $message): array {
    if (!$this->isEventType($message, CommentWasCreated::class) && !$this->isEventType($message, CommentWasEdited::class)) {
      return $message;
    }

    if (!isset($message['payload']['content'])) {
      return $message;
    }

    $message['payload']['text'] = htmlspecialchars_decode($message['payload']['content'], ENT_QUOTES | ENT_HTML5);
    unset($message['payload']['content']);

    return $message;
  }
}
