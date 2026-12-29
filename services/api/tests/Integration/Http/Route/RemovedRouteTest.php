<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class RemovedRouteTest extends HttpTestCase {
  use DrivesRoutes;

  /**
   * @return iterable<string, array{0: string, 1: string, 2?: string}>
   */
  public static function removed(): iterable {
    $routes = [
      ['POST', '/api/upload'],
      ['PUT', '/api/upload'],
      ['GET', '/api/image/{image}/detail'],
      ['GET', '/api/image/{image}/public'],
      ['PATCH', '/api/image/{image}'],
      ['DELETE', '/api/image/{image}'],
      ['PATCH', '/api/admin/image/{image}', 'admin'],
      ['DELETE', '/api/admin/image/{image}', 'admin'],
      ['GET', '/api/images'],
      ['GET', '/api/images/history'],
      ['GET', '/api/images/by-id?uuid[]={image}'],
      ['GET', '/api/images/exists'],
      ['GET', '/api/images/history/exists'],
      ['GET', '/api/collections/exists'],
      ['GET', '/api/collection/{collection}/items/exists'],
      ['GET', '/api/bookmarks/exists'],
      ['GET', '/api/shares/exists'],
      ['GET', '/api/tags/exists'],
      ['GET', '/api/notifications/exists'],
      ['PATCH', '/api/images/batch'],
      ['PUT', '/api/images/batch'],
      ['DELETE', '/api/images/batch-delete'],
      ['PUT', '/api/media/batch'],
      ['DELETE', '/api/media/batch'],
      ['POST', '/api/image/{image}/bookmark', 'nonOwner'],
      ['DELETE', '/api/image/{image}/bookmark', 'nonOwner'],
      ['GET', '/api/image/{image}/bookmark/status'],
      ['GET', '/api/image/{image}/bookmarkers'],
      ['GET', '/api/image/{image}/comments'],
      ['POST', '/api/image/{image}/comments'],
      ['PATCH', '/api/comment/{comment}'],
      ['DELETE', '/api/comment/{comment}'],
      ['GET', '/api/images/{image}/tags'],
      ['POST', '/api/images/{image}/tags/{tag}'],
      ['DELETE', '/api/images/{image}/tags/{tag}'],
      ['POST', '/api/image/{image}/share'],
      ['POST', '/api/collection/{collection}/share'],
      ['POST', '/api/collection'],
      ['PATCH', '/api/collection'],
      ['DELETE', '/api/collection'],
      ['GET', '/api/collection/{collection}'],
      ['GET', '/api/collection/{collection}/items'],
      ['POST', '/api/collection/{collection}/items/{image}'],
      ['DELETE', '/api/collection/{collection}/items/{image}'],
      ['PATCH', '/api/collection/items/order'],
      ['GET', '/api/collection/{collection}/cover'],
      ['GET', '/api/collection/{collection}/download'],
      ['GET', '/api/analytics/image', 'admin'],
    ];

    foreach ($routes as $route) {
      yield $route[0] . ' ' . $route[1] => $route;
    }
  }

  #[Test]
  #[DataProvider('removed')]
  public function theOldRouteIsNotFound(string $method, string $path, string $actor = 'owner'): void {
    $this->bootActors();
    $image = $this->image(true);
    $collection = $this->collection($image);
    $tag = $this->tagged('pinned');
    $comment = $this->postComment($this->ownerToken, $image, 'words');

    $status = $this->call($method, \strtr($path, [
      '{image}' => $image,
      '{collection}' => $collection,
      '{comment}' => $comment,
      '{tag}' => $tag,
    ]), $actor, $method === 'GET' ? null : [
      'id' => $collection,
      'name' => 'renamed',
      'content' => 'changed',
      'imageIds' => [$image],
      'collectionId' => $collection,
      'orderedItemIds' => [$image],
    ]);

    self::assertSame(404, $status, $this->content());
  }

  #[Test]
  public function oneItemHasNoRouteOfItsOwnForRemoval(): void {
    $this->bootActors();
    $image = $this->image();
    $collection = $this->collection($image);
    $item = $this->database()->fetchOne('SELECT uuid FROM item WHERE root_id = ? AND resource_id = ?', [$collection, $image]);
    self::assertIsString($item);

    $status = $this->call('DELETE', \sprintf('/api/feeds/%s/items/%s', $collection, $item));

    self::assertContains($status, [404, 405]);
    self::assertSame(1, $this->countRowsByColumn('item', 'uuid', $item));
  }
}
