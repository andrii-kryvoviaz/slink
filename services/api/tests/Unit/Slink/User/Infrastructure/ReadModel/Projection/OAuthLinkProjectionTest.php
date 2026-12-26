<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\ReadModel\Projection;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Event\OAuth\OAuthAccountWasLinked;
use Slink\User\Domain\Event\OAuth\OAuthAccountWasUnlinked;
use Slink\User\Domain\Repository\OAuthLinkRepositoryInterface;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\SubjectId;
use Slink\User\Infrastructure\ReadModel\Projection\OAuthLinkProjection;
use Slink\User\Infrastructure\ReadModel\View\OAuthLinkView;

final class OAuthLinkProjectionTest extends TestCase {

  #[Test]
  public function itCreatesViewOnAccountLinked(): void {
    $saved = [];
    $repository = $this->createStub(OAuthLinkRepositoryInterface::class);
    $repository->method('save')->willReturnCallback(function (OAuthLinkView $link) use (&$saved): void {
      $saved[] = $link->toPayload();
    });

    $projection = new OAuthLinkProjection($repository);

    $event = new OAuthAccountWasLinked(
      userId: ID::generate(),
      linkId: ID::generate(),
      provider: ProviderSlug::fromString('google'),
      sub: SubjectId::fromString('google-sub-123'),
      email: Email::fromString('user@example.com'),
      linkedAt: DateTime::now(),
    );

    $projection->handleOAuthAccountWasLinked($event);

    $this->assertSame([[
      'id' => $event->linkId->toString(),
      'userId' => $event->userId->toString(),
      'providerSlug' => 'google',
      'providerUserId' => 'google-sub-123',
      'providerEmail' => 'user@example.com',
      'linkedAt' => $event->linkedAt->toString(),
    ]], $saved);
  }

  #[Test]
  public function itDeletesViewOnAccountUnlinked(): void {
    $linkId = ID::generate();
    $linkView = $this->createStub(OAuthLinkView::class);

    $repository = $this->createMock(OAuthLinkRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findById')
      ->with($linkId->toString())
      ->willReturn($linkView);
    $repository->expects($this->once())
      ->method('delete')
      ->with($linkView);

    $projection = new OAuthLinkProjection($repository);

    $event = new OAuthAccountWasUnlinked(
      userId: ID::generate(),
      linkId: $linkId,
      provider: ProviderSlug::fromString('google'),
      sub: SubjectId::fromString('google-sub-123'),
    );

    $projection->handleOAuthAccountWasUnlinked($event);
  }

  #[Test]
  public function itHandlesUnlinkOfNonexistentLink(): void {
    $linkId = ID::generate();

    $repository = $this->createMock(OAuthLinkRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findById')
      ->with($linkId->toString())
      ->willReturn(null);
    $repository->expects($this->never())
      ->method('delete');

    $projection = new OAuthLinkProjection($repository);

    $event = new OAuthAccountWasUnlinked(
      userId: ID::generate(),
      linkId: $linkId,
      provider: ProviderSlug::fromString('google'),
      sub: SubjectId::fromString('google-sub-123'),
    );

    $projection->handleOAuthAccountWasUnlinked($event);
  }
}
