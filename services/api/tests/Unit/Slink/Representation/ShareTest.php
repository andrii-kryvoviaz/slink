<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Representation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Representation\Share;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;

final class ShareTest extends TestCase {
  #[Test]
  #[TestWith(['/media/a.png', '{"width":60,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.JPG', '{"width":60,"height":40,"filter":null,"format":"jpg"}'])]
  #[TestWith(['/media/a.webp?width=300&height=200&crop=1&filter=cool&s=x', '{"width":300,"height":200,"filter":"cool","format":"webp"}'])]
  #[TestWith(['/image/a.png?s=x&width=300', '{"width":300,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?width=0&s=x', '{"width":0,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?crop=1&s=x', '{"width":60,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?width=9223372036854775807&s=x', '{"width":9223372036854775807,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.mp4', '{"width":60,"height":40,"filter":null,"format":"mp4"}'])]
  public function theVariantOfALinkIsListedAsTheOldReleaseListedIt(string $address, string $variant): void {
    self::assertSame($variant, $this->variant($address, new Card('a.gif', null, '/a', format: 'gif', width: 60, height: 40)));
  }

  #[Test]
  #[TestWith(['/media/a.png?filter=bogus&s=x', '{"width":60,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?filter=none&s=x', '{"width":60,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?filter=&s=x', '{"width":60,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?width=-5&s=x', '{"width":-5,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.png?width=wide&height[]=3&filter[]=x', '{"width":60,"height":40,"filter":null,"format":"png"}'])]
  #[TestWith(['/media/a.a/b', '{"width":60,"height":40,"filter":null,"format":"gif"}'])]
  public function aBrokenAddressIsStillListed(string $address, string $variant): void {
    self::assertSame($variant, $this->variant($address, new Card('a.gif', null, '/a', format: 'gif', width: 60, height: 40)));
  }

  #[Test]
  public function aShareWithoutASizeOrAFormatListsNone(): void {
    self::assertSame(
      '{"width":null,"height":null,"filter":null,"format":null}',
      $this->variant('/collection/550e8400-e29b-41d4-a716-446655440000', null),
    );
  }

  private function variant(string $address, ?Card $card): string {
    $view = $this->createStub(ShareView::class);
    $view->method('getTargetPath')->willReturn($address);

    return \json_encode(new Share($view, '', $card)->variant, JSON_THROW_ON_ERROR);
  }
}
