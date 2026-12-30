<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\Transformation;
use Slink\Media\Domain\Enum\ImageFilter;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Share\Infrastructure\Service\ShareUrlBuilder;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Infrastructure\Security\HmacUrlSignature;

final class TransformationTest extends TestCase {
  private const string IMAGE = '3f0c1f9e-5b1a-4c57-9d35-0a6f2b7c8d91';
  private const string SECRET = 'variant-table-secret';

  private const array ADDRESSES = [
    '' => '',
    'width=300' => '?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511',
    'height=200' => '?height=200&s=a5a415adde7d4a61f78447a3a549c94ad8c1ac6268d5b63b610687a64b24775c',
    'width=300&height=200' => '?width=300&height=200&s=a56be991bf05c78e9f8d15c7febd68bd881e2e9cc15acbc8f63e701c4c436bf7',
    'width=300&height=200&crop=1' => '?width=300&height=200&crop=1&s=c15dd62ace23c6a44be51096bc5107d01631c5f4f27ccf5c6ac4ab1f15f1f028',
    'crop=1' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=true' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=TRUE' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=True' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=on' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=ON' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=yes' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=%201' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=%20true%20' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
    'crop=0' => '',
    'crop=false' => '',
    'crop=off' => '',
    'crop=no' => '',
    'crop=' => '',
    'crop=NO' => '',
    'width=' => '',
    'height=' => '',
    'width=0' => '?width=0&s=6e6556e5787c9867b178ce6b9b381c0cce0d3c7df6ddec7771732ece818766d4',
    'height=0' => '?height=0&s=2cd86544506921015e70e2209621430c0ce870095bb88ea2da014277bd89993f',
    'width=0&height=200' => '?width=0&height=200&s=8a522cbbfc2860417ad1fe3e4cb33c45a7b5fedf14c42e1d3e64972b11018bd6',
    'width=030' => '?width=30&s=699afa541c0b9b36db7f5a0a14f10a0eea2acbb8cd16198114e6ce07d6c60ad8',
    'width=-0' => '?width=0&s=6e6556e5787c9867b178ce6b9b381c0cce0d3c7df6ddec7771732ece818766d4',
    'width=00' => '?width=0&s=6e6556e5787c9867b178ce6b9b381c0cce0d3c7df6ddec7771732ece818766d4',
    'width=99999999999999999999' => '?width=9223372036854775807&s=41c0526e1b56d84b43a63f3767a935967a4b8a70cc079154b36552217d041f3b',
    'width=100000' => '?width=100000&s=a8d97f235116f0f4d6d492616771adb1fbf19e5c8e7216dce2fe7bb2d4f424ba',
    'filter=noir' => '?filter=noir&s=70041f389941f8d201c993b70acb76ad7ca33fa0f7ced921c3e2bac7e617ee51',
    'filter=dramatic' => '?filter=dramatic&s=b8359cac993ff85dfe74be7245f2537ddce8b6a9c7a9cd0c9fc8a0c8213be56f',
    'filter=sepia' => '?filter=sepia&s=79988a455a9381769cf86735e3a63f4680a30f81888f714ef8db0e38595391b2',
    'filter=warm' => '?filter=warm&s=68332f8ce8938c5ab3a85503999defed5b355cc7b57f8f1613c7a17ba9ebf80b',
    'filter=cool' => '?filter=cool&s=1eab6c75477d7ac9ce7e02aa28ef11d5594b432b4c1a51f7847ea6c6a8fba5c9',
    'filter=vivid' => '?filter=vivid&s=b465bf99b97cf2b2edb646718992ffb709670c835b3b364baf4cd4553083e2d0',
    'filter=fade' => '?filter=fade&s=92ff48e17c6d98588d01215dac6af8d8467e65d7e88db4fff57f284778f92c81',
    'other=1&width=300' => '?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511',
    'quality=10&width=300' => '?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511',
    's=forged&width=300' => '?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511',
    's=forged' => '',
    'WIDTH=300' => '',
    'width=1&width=300' => '?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511',
    'parameters[x]=1&width=300' => '?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511',
    'Width=5&crop=1' => '?crop=1&s=b10bce4bd4beb68f17266372fb4f7929856910c5ffba7584c65de3698344dc4b',
  ];

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function addresses(): iterable {
    foreach (self::ADDRESSES as $query => $address) {
      yield "?$query" => [$query, $address];
    }
  }

  #[Test]
  #[DataProvider('addresses')]
  public function aQueryKeepsTheAddressAndTheSignatureOfTheOldRelease(string $query, string $address): void {
    \parse_str($query, $parameters);
    $variant = new Variant(parameters: Transformation::fromQuery($parameters)->parameters());
    $target = new ShareUrlBuilder(new HmacUrlSignature(self::SECRET))->buildTargetPath(self::IMAGE, self::IMAGE . '.png', $variant);

    self::assertSame('/media/' . self::IMAGE . '.png' . $address, $target->toString());
  }

  #[Test]
  #[TestWith(['crop=01', 'crop'])]
  #[TestWith(['crop=2', 'crop'])]
  #[TestWith(['crop=maybe', 'crop'])]
  #[TestWith(['crop=t', 'crop'])]
  #[TestWith(['crop[]=1', 'crop'])]
  #[TestWith(['width=%2B30', 'width'])]
  #[TestWith(['width=%2030', 'width'])]
  #[TestWith(['width=30%20', 'width'])]
  #[TestWith(['width=30%0A', 'width'])]
  #[TestWith(['width=30.0', 'width'])]
  #[TestWith(['width=3e1', 'width'])]
  #[TestWith(['width=abc', 'width'])]
  #[TestWith(['width=-', 'width'])]
  #[TestWith(['width[]=30', 'width'])]
  #[TestWith(['width=0x1F', 'width'])]
  #[TestWith(['width=true', 'width'])]
  #[TestWith(['width=-5', 'width'])]
  #[TestWith(['height=-5', 'height'])]
  #[TestWith(['filter=NOIR', 'filter'])]
  #[TestWith(['filter=Noir', 'filter'])]
  #[TestWith(['filter=blur', 'filter'])]
  #[TestWith(['filter=none', 'filter'])]
  #[TestWith(['filter=', 'filter'])]
  #[TestWith(['filter=%20noir', 'filter'])]
  #[TestWith(['filter[]=noir', 'filter'])]
  public function aQueryItCannotReadIsRefusedByItsField(string $query, string $property): void {
    \parse_str($query, $parameters);

    $this->assertRefuses($property, static fn (): Transformation => Transformation::fromQuery($parameters));
  }

  /**
   * @param array{width?: int, height?: int} $facts
   */
  #[Test]
  #[TestWith([['width' => -1], 'width'])]
  #[TestWith([['height' => -1], 'height'])]
  public function aNegativeSizeIsRefusedByItsField(array $facts, string $property): void {
    $this->assertRefuses($property, static fn (): Transformation => new Transformation(...$facts));
  }

  /**
   * @param array{width?: int, height?: int} $facts
   */
  #[Test]
  #[TestWith([['width' => 0], 'width'])]
  #[TestWith([['width' => 30, 'height' => 0], 'height'])]
  public function aSizeOfZeroIsReadButShowsNothing(array $facts, string $property): void {
    $transformation = new Transformation(...$facts);

    self::assertSame($facts, $transformation->parameters());
    $this->assertRefuses($property, $transformation->visible(...));
  }

  #[Test]
  public function itDescribesWhatTheQueryAsksFor(): void {
    self::assertEquals(
      new Transformation(200, 100, true, ImageFilter::Noir),
      Transformation::fromQuery(['width' => '200', 'height' => '100', 'crop' => 'true', 'filter' => 'noir']),
    );
  }

  /**
   * @param \Closure(): Transformation $read
   */
  private function assertRefuses(string $property, \Closure $read): void {
    try {
      $read();
      self::fail('The transformation was accepted.');
    } catch (InvalidArgumentException $exception) {
      self::assertSame($property, $exception->getProperty());
    }
  }
}
