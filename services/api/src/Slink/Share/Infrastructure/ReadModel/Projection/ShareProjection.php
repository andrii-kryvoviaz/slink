<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\ReadModel\Projection;

use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Share\Domain\Event\SharePasswordWasSet;
use Slink\Share\Domain\Event\ShareExpirationWasSet;
use Slink\Share\Domain\Event\ShareWasCreated;
use Slink\Share\Domain\Event\ShareWasPublished;
use Slink\Share\Domain\Event\ShareWasRevoked;
use Slink\Share\Domain\Event\ShareWasUnpublished;
use Slink\Share\Domain\Event\ShortUrlWasAdded;
use Slink\Share\Domain\Event\ShortUrlWasRegenerated;
use Slink\Share\Domain\ValueObject\HashedSharePassword;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Repository\ShortUrlRepositoryInterface;
use Slink\Share\Domain\ValueObject\AccessControl;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Share\Infrastructure\ReadModel\View\ShortUrlView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;

final class ShareProjection extends AbstractProjection {
  public function __construct(
    private readonly ShareRepositoryInterface $shareRepository,
    private readonly ShortUrlRepositoryInterface $shortUrlRepository,
    private readonly ResourceRepositoryInterface $resourceRepository,
  ) {
  }

  public function handleShareWasCreated(ShareWasCreated $event): void {
    $resource = $this->resourceRepository->findById($event->resourceId->toString());

    if ($resource === null) {
      throw new NotFoundException();
    }

    $share = new ShareView(
      $event->id->toString(),
      $resource,
      $event->targetPath->toString(),
      $event->createdAt,
      AccessControl::initial($event->isPublished),
    );

    $this->shareRepository->add($share);

    if ($event->context->hasShortUrl()) {
      $this->createShortUrl($share, $event->context->getShortUrlId()?->toString(), $event->context->getShortCode());
    }
  }

  public function handleShareWasPublished(ShareWasPublished $event): void {
    $share = $this->shareRepository->findById($event->shareId->toString());

    if ($share === null) {
      return;
    }

    $share->markPublished();
  }

  public function handleShareWasUnpublished(ShareWasUnpublished $event): void {
    $share = $this->shareRepository->findById($event->shareId->toString());

    if ($share === null) {
      return;
    }

    $share->markUnpublished();
  }

  public function handleShareWasRevoked(ShareWasRevoked $event): void {
    $share = $this->shareRepository->findById($event->shareId->toString());

    if ($share === null) {
      return;
    }

    $this->shareRepository->remove($share);
  }

  public function handleShortUrlWasAdded(ShortUrlWasAdded $event): void {
    $share = $this->shareRepository->findById($event->shareId->toString());

    if ($share === null) {
      return;
    }

    $this->createShortUrl($share, $event->shortUrlId->toString(), $event->shortCode);
  }

  public function handleShortUrlWasRegenerated(ShortUrlWasRegenerated $event): void {
    $shortUrl = $this->shortUrlRepository->findByShareId($event->shareId->toString());

    if ($shortUrl === null) {
      return;
    }

    $shortUrl->changeShortCode($event->shortCode);
  }

  public function handleShareExpirationWasSet(ShareExpirationWasSet $event): void {
    $share = $this->shareRepository->findById($event->shareId->toString());

    if ($share === null) {
      return;
    }

    $share->expireAt($event->expiresAt);
  }

  public function handleSharePasswordWasSet(SharePasswordWasSet $event): void {
    $share = $this->shareRepository->findById($event->shareId->toString());

    if ($share === null) {
      return;
    }

    $share->setPassword($event->password);
  }

  private function createShortUrl(ShareView $share, ?string $shortUrlId, ?string $shortCode): void {
    if ($shortUrlId === null || $shortCode === null) {
      return;
    }

    $shortUrl = new ShortUrlView($shortUrlId, $share, $shortCode);
    $this->shortUrlRepository->add($shortUrl);
  }
}
