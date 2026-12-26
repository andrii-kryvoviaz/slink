<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Service\VisibilityInterface;

#[AsEntityListener(event: Events::postLoad, method: 'postLoad', entity: ImageView::class, entityManager: 'read_model')]
final readonly class ImagePublicityListener {
  public function __construct(
    private VisibilityInterface $visibility,
  ) {
  }

  public function postLoad(ImageView $image, PostLoadEventArgs $args): void {
    if ($image->isResolved()) {
      return;
    }

    /** @var \Doctrine\ORM\EntityManagerInterface $em */
    $em = $args->getObjectManager();
    $unitOfWork = $em->getUnitOfWork();
    $pending = [$image->getUuid() => $image];

    foreach ($unitOfWork->getIdentityMap()[ImageView::class] ?? [] as $loaded) {
      if (
        $loaded instanceof ImageView
        && !$unitOfWork->isUninitializedObject($loaded)
        && !$unitOfWork->isScheduledForInsert($loaded)
        && !$loaded->isResolved()
      ) {
        $pending[$loaded->getUuid()] = $loaded;
      }
    }

    $listed = array_flip($this->visibility->among(array_keys($pending)));

    foreach ($pending as $uuid => $view) {
      $view->resolve(isset($listed[$uuid]));
    }
  }
}
