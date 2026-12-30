<?php

declare(strict_types=1);

namespace UI\Http\Rest\EventSubscriber;

use Slink\Media\Application\Command\UploadMedia\UploadMediaCommand;
use Slink\Media\Domain\Exception\FileTooLargeException;
use Slink\Shared\Domain\ValueObject\Size;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use UI\Http\Rest\Controller\External\UploadController;

final readonly class UploadLimitSubscriber implements EventSubscriberInterface {
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', 1],
    ];
  }

  public function onControllerArguments(ControllerArgumentsEvent $event): void {
    if (!$event->getController() instanceof UploadController) {
      return;
    }

    $request = $event->getRequest();

    if (!$this->dropsFile($request) && !$this->dropsBody($request)) {
      return;
    }

    throw new FileTooLargeException(Size::parse((string) UploadedFile::getMaxFilesize())->toString());
  }

  private function dropsFile(Request $request): bool {
    $fields = [...\array_keys(UploadMediaCommand::ALIASES), ...\array_values(UploadMediaCommand::ALIASES)];

    return \array_any($fields, static function (string $field) use ($request): bool {
      $file = $request->files->get($field);

      return $file instanceof UploadedFile && $file->getError() === \UPLOAD_ERR_INI_SIZE;
    });
  }

  private function dropsBody(Request $request): bool {
    $limit = \ini_parse_quantity((string) \ini_get('post_max_size'));

    return $limit > 0 && (int) $request->headers->get('Content-Length') > $limit;
  }
}
