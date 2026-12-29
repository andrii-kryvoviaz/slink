<?php

declare(strict_types=1);

namespace Slink\Share\Domain;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\AccessRule\ExpirationAware;
use Slink\Share\Domain\AccessRule\PasswordProtected;
use Slink\Share\Domain\AccessRule\PublicationAware;
use Slink\Share\Domain\Event\SharePasswordWasSet;
use Slink\Share\Domain\Event\ShareExpirationWasSet;
use Slink\Share\Domain\Event\ShareWasCreated;
use Slink\Share\Domain\Event\ShareWasPublished;
use Slink\Share\Domain\Event\ShareWasRevoked;
use Slink\Share\Domain\Event\ShareWasUnpublished;
use Slink\Share\Domain\Event\ShortUrlWasAdded;
use Slink\Share\Domain\Event\ShortUrlWasRegenerated;
use Slink\Share\Domain\Exception\InvalidShareExpirationException;
use Slink\Share\Domain\ValueObject\AccessControl;
use Slink\Share\Domain\ValueObject\HashedSharePassword;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Domain\AbstractAggregateRoot;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Share\Infrastructure\ReadModel\View\ShortUrlView;

final class Share extends AbstractAggregateRoot implements PublicationAware, ExpirationAware, PasswordProtected {
  private ID $resourceId;
  private ResourceType $resourceType;
  private TargetPath $targetPath;
  private DateTime $createdAt;
  private ShareContext $context;
  private AccessControl $accessControl;

  protected function __construct(ID $id) {
    parent::__construct($id);
    $this->accessControl = AccessControl::initial(false);
  }

  public static function create(
    ID $id,
    ID $resourceId,
    ResourceType $resourceType,
    TargetPath $targetPath,
    DateTime $createdAt,
    ShareContext $context,
    bool $autoPublish,
  ): self {
    $share = new self($id);
    $share->recordThat(new ShareWasCreated(
      $id,
      $resourceId,
      $resourceType,
      $targetPath,
      $createdAt,
      $context,
      $autoPublish,
    ));

    return $share;
  }

  public static function fromView(ShareView $view, ?ShortUrlView $shortUrl): self {
    $share = new self(ID::fromString($view->getId()));
    $share->resourceId = ID::fromString($view->getResourceId());
    $share->resourceType = $view->getResourceType();
    $share->targetPath = TargetPath::fromString($view->getTargetPath());
    $share->createdAt = $view->getCreatedAt();
    $share->context = self::contextFrom($shortUrl);
    $share->accessControl = $view->getAccessControl();

    return $share;
  }

  private static function contextFrom(?ShortUrlView $shortUrl): ShareContext {
    $context = new ShareContext();

    if ($shortUrl === null) {
      return $context;
    }

    return $context->withShortUrl(ID::fromString($shortUrl->getId()), $shortUrl->getShortCode());
  }

  public function addShortUrl(?ID $shortUrlId, ?string $shortCode): void {
    if ($shortUrlId === null || $shortCode === null || $this->context->hasShortUrl()) {
      return;
    }

    $this->recordThat(new ShortUrlWasAdded(
      $this->aggregateRootId(),
      $shortUrlId,
      $shortCode,
    ));
  }

  protected function applyShareWasCreated(ShareWasCreated $event): void {
    $this->resourceId = $event->resourceId;
    $this->resourceType = $event->resourceType;
    $this->targetPath = $event->targetPath;
    $this->createdAt = $event->createdAt;
    $this->context = $event->context;
    $this->accessControl = AccessControl::initial($event->isPublished);
  }

  protected function applyShortUrlWasAdded(ShortUrlWasAdded $event): void {
    $this->context = $this->context->withShortUrl($event->shortUrlId, $event->shortCode);
  }

  public function hasStaleShortCode(int $expectedLength): bool {
    if ($this->accessControl->isPublished) {
      return false;
    }

    $currentCode = $this->context->getShortCode();
    if ($currentCode === null) {
      return false;
    }

    return strlen($currentCode) !== $expectedLength;
  }

  public function regenerateShortUrl(string $shortCode): void {
    if ($this->accessControl->isPublished) {
      return;
    }

    $shortUrlId = $this->context->getShortUrlId();
    if ($shortUrlId === null || $shortCode === $this->context->getShortCode()) {
      return;
    }

    $this->recordThat(new ShortUrlWasRegenerated(
      $this->aggregateRootId(),
      $shortUrlId,
      $shortCode,
    ));
  }

  protected function applyShortUrlWasRegenerated(ShortUrlWasRegenerated $event): void {
    $this->context = $this->context->withShortUrl($event->shortUrlId, $event->shortCode);
  }

  public function publish(): void {
    if ($this->accessControl->isPublished) {
      return;
    }

    $this->recordThat(new ShareWasPublished($this->aggregateRootId()));
  }

  protected function applyShareWasPublished(ShareWasPublished $event): void {
    $this->accessControl = $this->accessControl->publish();
  }

  public function unpublish(): void {
    if (!$this->accessControl->isPublished) {
      return;
    }

    $this->recordThat(new ShareWasUnpublished($this->aggregateRootId()));
  }

  protected function applyShareWasUnpublished(ShareWasUnpublished $event): void {
    $this->accessControl = $this->accessControl->unpublish();
  }

  public function revoke(): void {
    $this->recordThat(new ShareWasRevoked($this->aggregateRootId()));
  }

  public function setExpiration(?DateTime $expiresAt): void {
    if ($expiresAt?->isBeforeEquals(DateTime::now())) {
      throw new InvalidShareExpirationException();
    }

    $next = $this->accessControl->expireAt($expiresAt);

    if ($next === $this->accessControl) {
      return;
    }

    $this->recordThat(new ShareExpirationWasSet($this->aggregateRootId(), $expiresAt));
  }

  protected function applyShareExpirationWasSet(ShareExpirationWasSet $event): void {
    $this->accessControl = $this->accessControl->expireAt($event->expiresAt);
  }

  public function setPassword(#[\SensitiveParameter] ?string $plaintext): void {
    if ($this->accessControl->matchesPassword($plaintext)) {
      return;
    }

    $this->recordThat(new SharePasswordWasSet(
      $this->aggregateRootId(),
      HashedSharePassword::fromNullable($plaintext),
    ));
  }

  protected function applySharePasswordWasSet(SharePasswordWasSet $event): void {
    $this->accessControl = $this->accessControl->withPassword($event->password);
  }

  public function isPublished(): bool {
    return $this->accessControl->isPublished;
  }

  public function getAccessControl(): AccessControl {
    return $this->accessControl;
  }

  public function getExpiresAt(): ?DateTime {
    return $this->accessControl->expiresAt;
  }

  public function getPassword(): ?HashedSharePassword {
    return $this->accessControl->getPassword();
  }

  public function getId(): string {
    return $this->aggregateRootId()->toString();
  }

  public function getResourceId(): ID {
    return $this->resourceId;
  }

  public function getResourceType(): ResourceType {
    return $this->resourceType;
  }

  public function getTargetPath(): TargetPath {
    return $this->targetPath;
  }

  public function getCreatedAt(): DateTime {
    return $this->createdAt;
  }

  public function getContext(): ShareContext {
    return $this->context;
  }

  public function getShortCode(): ?string {
    return $this->context->getShortCode();
  }
}
