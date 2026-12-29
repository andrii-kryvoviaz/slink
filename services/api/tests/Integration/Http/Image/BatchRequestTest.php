<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

final class BatchRequestTest extends HttpTestCase {
  use DrivesContracts;

  private const array Operations = ['tags', 'collections', 'visibility', 'delete'];

  /**
   * @return iterable<string, array{string, array<string, mixed>}>
   */
  public static function malformed(): iterable {
    foreach (self::Operations as $operation) {
      yield $operation . ' without ids' => [$operation, ['isPublic' => true]];
      yield $operation . ' of no ids' => [$operation, ['ids' => [], 'isPublic' => true]];
      yield $operation . ' of a blank id' => [$operation, ['ids' => [''], 'isPublic' => true]];
      yield $operation . ' of no uuid' => [$operation, ['ids' => ['image'], 'isPublic' => true]];
      yield $operation . ' of a number' => [$operation, ['ids' => [1], 'isPublic' => true]];
      yield $operation . ' of a text' => [$operation, ['ids' => self::UNKNOWN_ID, 'isPublic' => true]];
    }

    foreach (['tags', 'collections'] as $operation) {
      foreach (['add', 'remove'] as $list) {
        yield \sprintf('%s to %s without a uuid', $operation, $list) => [$operation, ['ids' => [self::UNKNOWN_ID], $list => ['name']]];
        yield \sprintf('%s to %s with a blank', $operation, $list) => [$operation, ['ids' => [self::UNKNOWN_ID], $list => ['']]];
        yield \sprintf('%s to %s as a text', $operation, $list) => [$operation, ['ids' => [self::UNKNOWN_ID], $list => self::UNKNOWN_ID]];
      }
    }

    yield 'visibility without a value' => ['visibility', ['ids' => [self::UNKNOWN_ID]]];
    yield 'visibility with a text' => ['visibility', ['ids' => [self::UNKNOWN_ID], 'isPublic' => 'image']];
    yield 'delete with a text' => ['delete', ['ids' => [self::UNKNOWN_ID], 'preserveOnDisk' => 'image']];
  }

  /**
   * @param array<string, mixed> $body
   */
  #[Test]
  #[DataProvider('malformed')]
  public function aMalformedBodyIsRefused(string $operation, array $body): void {
    self::assertSame(422, $this->sendJson('POST', '/api/media/batch/' . $operation, $this->actor('owner'), $body));
  }

  #[Test]
  #[TestWith(['tags'])]
  #[TestWith(['collections'])]
  #[TestWith(['visibility'])]
  #[TestWith(['delete'])]
  public function aBatchTakesUpToAThousandIds(string $operation): void {
    $token = $this->actor('owner');
    $ids = \array_map(static fn (): string => ID::generate()->toString(), \range(1, 1000));

    self::assertSame(200, $this->sendJson('POST', '/api/media/batch/' . $operation, $token, ['ids' => $ids, 'isPublic' => true]));
    self::assertSame(
      ['processed' => [], 'failed' => \array_map(static fn (string $id): array => ['id' => $id, 'reason' => 'not_found'], $ids)],
      $this->responsePayload(),
    );

    self::assertSame(422, $this->sendJson('POST', '/api/media/batch/' . $operation, $token, ['ids' => [...$ids, self::UNKNOWN_ID], 'isPublic' => true]));
  }
}
