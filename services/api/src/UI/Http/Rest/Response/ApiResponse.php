<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class ApiResponse extends JsonResponse {

  /**
   * @param array<string, mixed> $payload
   * @param int $status
   * @return self
   */
  public static function fromPayload(array $payload, int $status = self::HTTP_OK): self {
    return new self($payload, $status);
  }

  /**
   * @param \JsonSerializable $serializable
   * @param int $status
   * @return self
   */
  public static function fromSerializable(\JsonSerializable $serializable, int $status = self::HTTP_OK): self {
    return self::fromPayload($serializable->jsonSerialize(), $status);
  }

  /**
   * @param int $status
   * @param list<Cookie> $cookies
   * @return self
   */
  public static function empty(int $status = self::HTTP_NO_CONTENT, array $cookies = []): self {
    $response = new self(null, $status);

    foreach ($cookies as $cookie) {
      $response->headers->setCookie($cookie);
    }

    return $response;
  }

  public static function redirect(string $url, int $status = self::HTTP_FOUND): RedirectResponse {
    return new RedirectResponse($url, $status);
  }

  /**
   * @param string|null $id
   * @param string|null $location
   * @return self
   */
  public static function created(?string $id = null, ?string $location = null): self {
    return new self(
      $id ? ['id' => $id] : null,
      self::HTTP_CREATED,
      ($location) ? ['location' => $location] : []
    );
  }

  /**
   * @param Item $resource
   * @param int $status
   * @return self
   */
  public static function one(Item $resource, int $status = self::HTTP_OK): self {
    return new self(
      [
        'data' => self::model($resource),
        ...(empty($resource->relationships) ? [] : ['relationships' => self::relations($resource->relationships)]),
      ],
      $status
    );
  }

  /**
   * @param iterable<int,mixed> $items
   * @return array<int, array<string, mixed>|object|string>
   */
  private static function formatItemsArray(iterable $items): array {
    /**
     * @psalm-suppress MissingClosureParamType
     *
     * @param array|Item $data
     *
     * @return array<string, mixed>|object|string
     */
    $transformer = fn(array|Item $data): array|object|string => $data instanceof Item ? self::model($data) : $data;

//    return \array_map($transformer, $items);
//    dd($items, iterator_to_array($items));

    $result = [];
    foreach ($items as $item) {
      $result[] = $transformer($item);
    }
    return $result;
  }

  /**
   * @param array<int,mixed> $items
   * @param int $status
   * @return self
   */
  public static function list(array $items, int $status = self::HTTP_OK): self {
    return new self(
      [
        'data' => self::formatItemsArray($items),
      ],
      $status
    );
  }

  /**
   * @param Collection $collection
   * @param Request $request
   * @param int $status
   * @return self
   */
  public static function collection(Collection $collection, Request $request, int $status = self::HTTP_OK): self {
    $meta = [
      'size' => $collection->limit,
      'total' => $collection->total,
    ];

    if ($collection->page !== null) {
      $meta['page'] = $collection->page;
    }

    if ($collection->nextCursor) {
      $meta['nextCursor'] = $collection->nextCursor;
    }

    if ($collection->prevCursor) {
      $meta['prevCursor'] = $collection->prevCursor;
    }

    $next = NextLink::of($request, $collection);

    if ($next !== null) {
      $meta['next'] = $next;
    }

    return new self(
      [
        'meta' => $meta,
        'data' => self::formatItemsArray($collection->data),
      ],
      $status
    );
  }

  /**
   * @param Item $item
   * @return array<string, mixed>|object|string
   */
  private static function model(Item $item): array|object|string {
    return $item->resource;
  }

  /**
   * @param Item[] $relations
   * @return array<string, mixed>
   */
  private static function relations(array $relations): array {
    $result = [];

    foreach ($relations as $relation) {
      $result[$relation->type] = [
        'data' => self::model($relation),
      ];
    }

    return $result;
  }
}