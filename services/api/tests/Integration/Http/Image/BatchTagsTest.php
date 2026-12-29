<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

final class BatchTagsTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $image = '';
  private string $other = '';
  private string $first = '';
  private string $second = '';
  private string $third = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerToken = $this->actor('owner');
    $this->first = $this->createTag($this->ownerToken, 'first');
    $this->second = $this->createTag($this->ownerToken, 'second');
    $this->third = $this->createTag($this->ownerToken, 'third');
    $this->image = $this->tagged($this->first, $this->second);
    $this->other = $this->tagged($this->second);
  }

  private function tagged(string ...$tagIds): string {
    self::assertSame(201, $this->uploadImageWithFields($this->ownerToken, ['tagIds' => \array_values($tagIds)]));

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function database(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    return $entityManager->getConnection();
  }

  /**
   * @param list<string> $ids
   * @param array{add?: list<string>, remove?: list<string>} $change
   * @phpstan-impure
   */
  private function change(array $ids, array $change): int {
    $this->database();

    return $this->sendJson('POST', '/api/media/batch/tags', $this->ownerToken, ['ids' => $ids, ...$change]);
  }

  /**
   * @param list<string> $expected
   */
  private function assertTags(array $expected, string $imageId): void {
    self::assertEqualsCanonicalizing(
      $expected,
      $this->database()->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [$imageId]),
    );
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function stored(): array {
    return [
      ...$this->database()->fetchAllAssociative('SELECT * FROM media ORDER BY uuid'),
      ...$this->database()->fetchAllAssociative('SELECT * FROM resource_tag ORDER BY resource_id, tag_id'),
    ];
  }

  #[Test]
  public function aTagInNeitherListStaysAsItIsOnEveryImage(): void {
    self::assertSame(200, $this->change([$this->image, $this->other], ['remove' => [$this->second], 'add' => [$this->third]]));

    self::assertSame(['processed' => [$this->image, $this->other], 'failed' => []], $this->responsePayload());
    $this->assertTags([$this->first, $this->third], $this->image);
    $this->assertTags([$this->third], $this->other);
  }

  #[Test]
  public function aTagToRemoveAndToAddEndsUpOnEveryImage(): void {
    self::assertSame(200, $this->change([$this->image, $this->other], ['remove' => [$this->first], 'add' => [$this->first]]));

    $this->assertTags([$this->first, $this->second], $this->image);
    $this->assertTags([$this->first, $this->second], $this->other);
  }

  #[Test]
  public function repeatingARequestChangesNothing(): void {
    $change = ['remove' => [$this->second, $this->second], 'add' => [$this->third, $this->third]];
    self::assertSame(200, $this->change([$this->image, $this->other], $change));
    $stored = $this->stored();

    self::assertSame(200, $this->change([$this->image, $this->other], $change));

    self::assertSame(['processed' => [$this->image, $this->other], 'failed' => []], $this->responsePayload());
    self::assertSame($stored, $this->stored());
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith([false])]
  public function addingATagTheOwnerCannotUseRefusesTheWholeRequest(bool $exists): void {
    $refused = self::UNKNOWN_ID;

    if ($exists) {
      $refused = $this->createTag($this->actor('nonOwner'), 'foreign');
    }

    $stored = $this->stored();

    self::assertSame(404, $this->change([$this->image, self::UNKNOWN_ID], ['remove' => [$this->first], 'add' => [$this->third, $refused]]));

    self::assertSame($stored, $this->stored());
  }

  #[Test]
  public function removingATagTheOwnerCannotUseIsIgnored(): void {
    $foreign = $this->createTag($this->actor('nonOwner'), 'foreign');
    $this->database()->insert('resource_tag', ['resource_id' => $this->image, 'tag_id' => $foreign]);

    self::assertSame(200, $this->change([$this->image], ['remove' => [$foreign, self::UNKNOWN_ID, $this->first]]));

    self::assertSame(['processed' => [$this->image], 'failed' => []], $this->responsePayload());
    $this->assertTags([$this->second, $foreign], $this->image);
  }

  #[Test]
  public function anUnownedImageIsNotTaggedInABatch(): void {
    $this->database()->update('resource', ['user_id' => null], ['uuid' => $this->other]);

    self::assertSame(200, $this->change([$this->image, $this->other], ['add' => [$this->third]]));

    self::assertSame(
      ['processed' => [$this->image], 'failed' => [['id' => $this->other, 'reason' => 'forbidden']]],
      $this->responsePayload(),
    );
    $this->assertTags([$this->second], $this->other);
  }
}
