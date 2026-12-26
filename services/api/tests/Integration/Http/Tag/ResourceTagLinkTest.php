<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1220')]
final class ResourceTagLinkTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('link-owner@local.test', 'linkowner', self::PASSWORD);
    $this->createUser('link-non-owner@local.test', 'linknonowner', self::PASSWORD);
    $this->ownerToken = $this->login('linkowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('linknonowner', self::PASSWORD);
  }

  #[Test]
  public function deletingATagRemovesItsLinksAndThoseOfItsChildren(): void {
    $travel = $this->createTag($this->ownerToken, 'travel');
    $alps = $this->createChild($travel, 'alps');
    $work = $this->createTag($this->ownerToken, 'work');
    $image = $this->uploadImage($this->ownerToken, false);

    foreach ([$travel, $alps, $work] as $tag) {
      $this->attach($image, $tag);
    }

    self::assertEqualsCanonicalizing([$travel, $alps, $work], $this->linksOf($image));
    self::assertSame(204, $this->sendJson('DELETE', '/api/tags/' . $travel, $this->ownerToken));
    self::assertSame([$work], $this->linksOf($image));
  }

  #[Test]
  #[TestWith(['alps'], 'the tagged tag')]
  #[TestWith(['travel'], 'the parent of the tagged tag')]
  public function movingATagKeepsItsLinks(string $moved): void {
    $travel = $this->createTag($this->ownerToken, 'travel');
    $tags = ['travel' => $travel, 'alps' => $this->createChild($travel, 'alps')];
    $work = $this->createTag($this->ownerToken, 'work');
    $image = $this->uploadImage($this->ownerToken, false);
    $this->attach($image, $tags['alps']);

    $status = $this->sendJson('PATCH', '/api/tags/move', $this->ownerToken, ['id' => $tags[$moved], 'newParentId' => $work]);

    self::assertSame(204, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame([$tags['alps']], $this->linksOf($image));
    self::assertSame([$image], \array_column($this->rows('/api/images/history?tagIds[]=' . $work, $this->ownerToken), 'id'));
  }

  #[Test]
  public function theTagCommandRefusesACollectionAndWritesNoLink(): void {
    $tag = $this->createTag($this->ownerToken, 'travel');
    $collection = $this->createCollection($this->ownerToken);

    $status = $this->sendJson('POST', $this->imageTag($collection, $tag), $this->ownerToken);

    self::assertSame(404, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame([], $this->linksOf($collection));
  }

  #[Test]
  public function anImageWithoutAnOwnerTakesAndDropsASignedInUsersOwnTagButDoesNotListIt(): void {
    $this->setAccessSettings(['allowGuestUploads' => true]);
    $image = $this->uploadAsGuest();
    $tag = $this->createTag($this->nonOwnerToken, 'found');
    $foreign = $this->createTag($this->ownerToken, 'foreign');
    $list = \sprintf('/api/images/%s/tags', $image);

    self::assertSame(401, $this->sendJson('GET', $list));
    self::assertSame(401, $this->sendJson('POST', $this->imageTag($image, $tag)));
    self::assertSame(204, $this->sendJson('POST', $this->imageTag($image, $tag), $this->nonOwnerToken));
    self::assertSame(400, $this->sendJson('POST', $this->imageTag($image, $foreign), $this->nonOwnerToken));
    self::assertSame([$tag], $this->linksOf($image));
    self::assertSame(400, $this->sendJson('GET', $list, $this->nonOwnerToken));
    self::assertSame(401, $this->sendJson('DELETE', $this->imageTag($image, $tag)));
    self::assertSame(204, $this->sendJson('DELETE', $this->imageTag($image, $tag), $this->nonOwnerToken));
    self::assertSame([], $this->linksOf($image));
  }

  private function createChild(string $parentId, string $name): string {
    self::assertSame(201, $this->sendJson('POST', '/api/tags', $this->ownerToken, ['name' => $name, 'parentId' => $parentId]));

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function imageTag(string $imageId, string $tagId): string {
    return \sprintf('/api/images/%s/tags/%s', $imageId, $tagId);
  }

  private function attach(string $imageId, string $tagId): void {
    self::assertSame(204, $this->sendJson('POST', $this->imageTag($imageId, $tagId), $this->ownerToken));
  }

  private function uploadAsGuest(): string {
    $this->client->request('POST', '/api/upload', [], ['image' => $this->sampleImage()]);
    $response = $this->client->getResponse();
    self::assertContains($response->getStatusCode(), [200, 201], (string) $response->getContent());

    return $this->extractId((string) $response->getContent());
  }

  /**
   * @return list<mixed>
   */
  private function linksOf(string $resourceId): array {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager->getConnection()->fetchFirstColumn(
      'SELECT tag_id FROM resource_tag WHERE resource_id = ?',
      [$resourceId],
    );
  }
}
