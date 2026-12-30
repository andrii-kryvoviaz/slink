<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Application\Service;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Share\Application\Service\ShareAccessGuard;
use Slink\Share\Application\Service\ShareMatcher;
use Slink\Share\Domain\AccessRule\NotExpiredRule;
use Slink\Share\Domain\AccessRule\PasswordRule;
use Slink\Share\Domain\AccessRule\PublishedRule;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Service\PlayableMetaProviderInterface;
use Slink\Share\Domain\Service\ShareUnlockVerifierInterface;
use Slink\Share\Domain\ValueObject\HashedSharePassword;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Security\HmacUrlSignature;

#[Group('sc-1231')]
final class ShareMatcherTest extends TestCase {
  private const string RESOURCE = '550e8400-e29b-41d4-a716-446655440000';
  private const string OTHER_RESOURCE = '660e8400-e29b-41d4-a716-446655440000';
  private const string NEWER = '11111111-1111-4111-8111-111111111111';
  private const string OLDER = '22222222-2222-4222-8222-222222222222';
  private const array PARAMS = ['width' => 300, 'filter' => 'cool'];
  private const array VARIANT = ['width' => 300, 'filter' => 'cool'];
  private const array ORIGINALS = ['mp4', 'webm'];
  private const array PREVIEWS = ['webp', 'jpg', 'png'];

  private HmacUrlSignature $signature;

  protected function setUp(): void {
    parent::setUp();

    $this->signature = new HmacUrlSignature('test-secret');
  }

  #[Test]
  public function aPlainShareOpensThePlainFileOfItsResourceOnly(): void {
    $matcher = $this->matcher($this->share(self::NEWER, '/image/test.jpg'));

    self::assertTrue($this->allows($matcher, new Variant('jpg')));
    self::assertFalse($this->allows($matcher, new Variant('jpg'), self::OTHER_RESOURCE));
  }

  #[Test]
  #[TestWith(['/image/test.jpg'])]
  #[TestWith(['/media/test.jpg'])]
  public function aPlainShareOpensNoTransform(string $target): void {
    $matcher = $this->matcher($this->share(self::NEWER, $target));

    self::assertFalse($this->allows($matcher, new Variant('jpg', self::VARIANT)));
  }

  #[Test]
  public function aVariantShareOpensItsVariantInAnyParamOrder(): void {
    $matcher = $this->matcher($this->share(self::NEWER, $this->variant('/image/test.jpg')));

    self::assertTrue($this->allows($matcher, new Variant('jpg', self::VARIANT)));
    self::assertTrue($this->allows($matcher, new Variant('jpg', \array_reverse(self::VARIANT))));
  }

  #[Test]
  public function aVariantShareOpensNeitherThePlainFileNorAnotherVariant(): void {
    $matcher = $this->matcher($this->share(self::NEWER, $this->variant('/image/test.jpg')));

    self::assertFalse($this->allows($matcher, new Variant('jpg')));
    self::assertFalse($this->allows($matcher, new Variant('jpg', ['width' => 301, 'filter' => 'cool'])));
    self::assertFalse($this->allows($matcher, new Variant('jpg', ['width' => 300])));
  }

  #[Test]
  public function aStoredSignatureOfAnotherResourceOrOfNothingOpensNothing(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, $this->variant('/image/test.jpg', self::OTHER_RESOURCE)),
      $this->share(self::OLDER, '/image/test.jpg?width=300&filter=cool&s=' . \str_repeat('0', 64)),
    );

    self::assertFalse($this->allows($matcher, new Variant('jpg', self::VARIANT)));
  }

  #[Test]
  #[TestWith(['/image/test.jpg?width=300&filter=cool'])]
  #[TestWith(['/image/test.jpg?width=300&filter=cool&s='])]
  #[TestWith(['/image/test.jpg?width[]=300'])]
  public function aStoredVariantWithoutASignatureOpensNothing(string $target): void {
    $matcher = $this->matcher($this->share(self::NEWER, $target));

    self::assertFalse($this->allows($matcher, new Variant('jpg', self::VARIANT)));
    self::assertFalse($this->allows($matcher, new Variant('jpg')));
  }

  #[Test]
  public function aShareStaysWithinItsFormat(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/media/test.webp'),
      $this->share(self::OLDER, $this->variant('/media/test.avif')),
    );

    self::assertTrue($this->allows($matcher, new Variant('webp')));
    self::assertTrue($this->allows($matcher, new Variant('avif', self::VARIANT)));
    self::assertFalse($this->allows($matcher, new Variant('png')));
    self::assertFalse($this->allows($matcher, new Variant('webp', self::VARIANT)));
    self::assertFalse($this->allows($matcher, new Variant('avif')));
  }

  #[Test]
  #[TestWith(['webp'])]
  #[TestWith(['jpg'])]
  public function aShareOfAnOriginalOpensItsPreviewsUnderTheSameRule(string $preview): void {
    $plain = $this->matcher($this->share(self::NEWER, '/media/test.mp4'));
    $signed = $this->matcher($this->share(self::NEWER, $this->variant('/media/test.mp4')));

    self::assertTrue($this->allows($plain, new Variant($preview), playable: $this->playable()));
    self::assertFalse($this->allows($plain, new Variant($preview, self::VARIANT), playable: $this->playable()));
    self::assertTrue($this->allows($signed, new Variant($preview, self::VARIANT), playable: $this->playable()));
    self::assertFalse($this->allows($signed, new Variant($preview), playable: $this->playable()));
    self::assertFalse($this->allows($plain, new Variant('webm'), playable: $this->playable()));
  }

  #[Test]
  public function aShareOfAPreviewOpensThatPreviewOnly(): void {
    $matcher = $this->matcher($this->share(self::NEWER, '/media/test.webp'));

    self::assertTrue($this->allows($matcher, new Variant('webp'), playable: $this->playable()));
    self::assertFalse($this->allows($matcher, new Variant('jpg'), playable: $this->playable()));
    self::assertFalse($this->allows($matcher, new Variant('mp4'), playable: $this->playable()));
  }

  #[Test]
  public function onlyAPlainShareOfTheOriginalOpensTheResource(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/media/test.webp'),
      $this->share(self::OLDER, $this->variant('/media/test.mp4')),
    );

    self::assertFalse($matcher->opens(self::RESOURCE, $this->playable()));
    self::assertTrue($this->matcher($this->share(self::NEWER, '/media/test.mp4'))->opens(self::RESOURCE, $this->playable()));
  }

  #[Test]
  #[TestWith(['avif'])]
  #[TestWith(['jpeg'])]
  public function aShareOfAnyOtherTargetOpensItsOwnExtensionOnly(string $format): void {
    $matcher = $this->matcher($this->share(self::NEWER, '/media/test.' . $format));

    self::assertTrue($this->allows($matcher, new Variant($format), playable: $this->playable()));

    foreach (['webp', 'jpg', 'png', 'mp4'] as $other) {
      self::assertFalse($this->allows($matcher, new Variant($other), playable: $this->playable()), $other);
    }

    self::assertFalse($matcher->opens(self::RESOURCE, $this->playable()));
  }

  #[Test]
  #[TestWith(['JPG'])]
  #[TestWith(['jpgx'])]
  public function anExtensionIsComparedAsAWhole(string $extension): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, $this->variant('/image/test.jpg')),
      $this->share(self::OLDER, '/image/test.jpg'),
    );

    self::assertFalse($this->allows($matcher, new Variant($extension)));
    self::assertFalse($this->allows($matcher, new Variant($extension, self::VARIANT)));
  }

  #[Test]
  public function anEmptyExtensionOpensNothing(): void {
    $matcher = $this->matcher($this->share(self::NEWER, '/media/' . self::RESOURCE));

    self::assertFalse($this->allows($matcher, new Variant('')));
  }

  #[Test]
  public function anUnpublishedShareIsDroppedBeforeItsPasswordOrExpiryIsRead(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/image/test.jpg', published: false, locked: true),
      $this->share(self::OLDER, '/image/test.jpg', published: false, expired: true),
    );

    self::assertFalse($this->allows($matcher, new Variant('jpg')));
  }

  /**
   * @param array<string, bool> $newer
   */
  #[Test]
  #[TestWith([['published' => false]])]
  #[TestWith([['locked' => true]])]
  #[TestWith([['expired' => true]])]
  public function anOlderOpenShareIsNotMaskedByANewerClosedOne(array $newer): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/image/test.jpg', ...$newer),
      $this->share(self::OLDER, '/image/test.jpg'),
    );

    self::assertTrue($this->allows($matcher, new Variant('jpg')));
  }

  #[Test]
  public function theNewestLockedShareAsksForItsPassword(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/image/test.jpg', locked: true),
      $this->share(self::OLDER, '/image/test.jpg', locked: true),
    );

    self::assertSame(self::NEWER, $this->lockedShare($matcher));
  }

  #[Test]
  public function aLockedShareIsReportedBeforeAnExpiredOne(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/image/test.jpg', expired: true),
      $this->share(self::OLDER, '/image/test.jpg', locked: true),
    );

    self::assertSame(self::OLDER, $this->lockedShare($matcher));
  }

  #[Test]
  public function anExpiredShareIsReportedWhenNothingElseMatches(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/image/test.jpg', published: false),
      $this->share(self::OLDER, '/image/test.jpg', expired: true),
    );

    $this->expectException(ShareExpiredException::class);

    $this->allows($matcher, new Variant('jpg'));
  }

  #[Test]
  public function aClosedShareOfAnotherVariantIsNotReported(): void {
    $matcher = $this->matcher(
      $this->share(self::NEWER, '/image/test.png', locked: true),
      $this->share(self::OLDER, $this->variant('/image/test.jpg'), expired: true),
    );

    self::assertFalse($this->allows($matcher, new Variant('jpg')));
  }

  #[Test]
  #[TestWith([null])]
  #[TestWith([''])]
  #[TestWith(['bad-sig'])]
  public function aTransformWithoutAValidSignatureOpensNothing(?string $signature): void {
    self::assertFalse($this->requestTransform($signature));
  }

  #[Test]
  public function aSignatureOfOtherParamsOpensNothing(): void {
    $signature = $this->signature->sign(self::RESOURCE, [...self::PARAMS, 'width' => 301]);

    self::assertFalse($this->requestTransform($signature));
  }

  #[Test]
  public function theSignatureIsCheckedBeforeTheShare(): void {
    self::assertFalse($this->requestTransform(null, locked: true));
  }

  private function requestTransform(?string $signature, bool $locked = false): bool {
    $matcher = $this->matcher($this->share(self::NEWER, $this->variant('/image/test.jpg'), locked: $locked));

    return $matcher->allows(self::RESOURCE, new Variant('jpg', self::VARIANT), $signature);
  }

  private function allows(
    ShareMatcher $matcher,
    Variant $variant,
    string $resourceId = self::RESOURCE,
    ?PlayableMetaProviderInterface $playable = null,
  ): bool {
    $parameters = $variant->parameters;
    $signature = null;

    if ($parameters !== []) {
      $signature = $this->signature->sign($resourceId, $parameters);
    }

    return $matcher->allows($resourceId, $variant, $signature, $playable);
  }

  private function playable(): PlayableMetaProviderInterface {
    $playable = $this->createStub(PlayableMetaProviderInterface::class);
    $playable->method('plays')->willReturnCallback(static fn (string $extension): bool => \in_array($extension, self::ORIGINALS, true));
    $playable->method('previews')->willReturnCallback(static fn (string $extension): bool => \in_array($extension, self::PREVIEWS, true));

    return $playable;
  }

  private function lockedShare(ShareMatcher $matcher): string {
    try {
      $this->allows($matcher, new Variant('jpg'));
    } catch (SharePasswordRequiredException $exception) {
      return $exception->getShareId();
    }

    self::fail('No share asked for its password.');
  }

  private function matcher(ShareView ...$shares): ShareMatcher {
    $repository = $this->createStub(ShareRepositoryInterface::class);
    $repository->method('findAllByShareable')->willReturnMap([
      [self::RESOURCE, $shares],
      [self::OTHER_RESOURCE, []],
    ]);

    $verifier = $this->createStub(ShareUnlockVerifierInterface::class);
    $verifier->method('isVerified')->willReturn(false);

    return new ShareMatcher(
      $repository,
      new ShareAccessGuard([new NotExpiredRule(), new PasswordRule($verifier), new PublishedRule()]),
      $this->signature,
    );
  }

  private function variant(string $path, string $resourceId = self::RESOURCE): string {
    return $path . '?' . \http_build_query([...self::PARAMS, 's' => $this->signature->sign($resourceId, self::PARAMS)]);
  }

  private function share(
    string $id,
    string $target,
    bool $published = true,
    bool $locked = false,
    bool $expired = false,
  ): ShareView&Stub {
    $share = $this->createStub(ShareView::class);
    $share->method('getId')->willReturn($id);
    $share->method('getTargetPath')->willReturn($target);
    $share->method('isPublished')->willReturn($published);
    $share->method('getPassword')->willReturn($locked ? HashedSharePassword::fromNullableHash('hash') : null);
    $share->method('getExpiresAt')->willReturn($expired ? DateTime::fromString('2000-01-01T00:00:00+00:00') : null);

    return $share;
  }
}
