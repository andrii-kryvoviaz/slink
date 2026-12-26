<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Symfony\Component\HttpFoundation\Request;
use UI\Http\Rest\Response\ApiResponse;

final class ApiResponseTagTest extends TestCase {

  #[Test]
  public function itCreatesEmptyResponseForTagDeletion(): void {
    $response = ApiResponse::empty();
    
    $this->assertEquals(204, $response->getStatusCode());
  }

  #[Test]
  public function itCreatesListResponseForArrayOfItems(): void {
    $tagView = $this->createStub(TagView::class);
    $items = [Item::fromEntity($tagView)];
    
    $response = ApiResponse::list($items);
    
    $this->assertEquals(200, $response->getStatusCode());
  }

  #[Test]
  public function itCreatesCollectionWithMetadata(): void {
    $tagView = $this->createStub(TagView::class);
    $item = Item::fromEntity($tagView);
    $collection = new Collection(2, 5, 15, [$item]);
    
    $response = ApiResponse::collection($collection, new Request());
    $content = json_decode($response->getContent() ?: '', true);
    
    $this->assertArrayHasKey('meta', $content);
    $this->assertEquals(2, $content['meta']['page']);
    $this->assertEquals(5, $content['meta']['size']);
    $this->assertEquals(15, $content['meta']['total']);
    $this->assertArrayHasKey('data', $content);
  }
}