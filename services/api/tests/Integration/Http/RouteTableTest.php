<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

#[Group('sc-1210')]
#[Group('sc-1226')]
#[Group('sc-1722')]
final class RouteTableTest extends HttpTestCase {
  private const array Outside = ['/c/{}', '/i/{}', '/v/{}'];

  private const array Routes = [
    '/api/admin/media/{}' => ['DELETE', 'PATCH'],
    '/api/admin/oauth/providers' => ['GET', 'POST'],
    '/api/admin/oauth/providers/sort-order' => ['PATCH'],
    '/api/admin/oauth/providers/{}' => ['DELETE', 'PUT'],
    '/api/analytics/media' => ['GET'],
    '/api/analytics/user' => ['GET'],
    '/api/auth/login' => ['POST'],
    '/api/auth/logout' => ['POST'],
    '/api/auth/refresh' => ['POST'],
    '/api/auth/signup' => ['POST'],
    '/api/auth/sso/authorize' => ['POST'],
    '/api/auth/sso/link' => ['POST'],
    '/api/auth/sso/providers' => ['GET'],
    '/api/auth/sso/token' => ['POST'],
    '/api/bookmarks' => ['GET'],
    '/api/branding/logo' => ['GET'],
    '/api/collections' => ['GET', 'POST'],
    '/api/collections/{}' => ['DELETE', 'GET', 'PATCH'],
    '/api/collections/{}/cover' => ['GET'],
    '/api/collections/{}/download' => ['GET'],
    '/api/external/upload' => ['POST', 'PUT'],
    '/api/feeds/{}' => ['PATCH'],
    '/api/feeds/{}/groups' => ['POST'],
    '/api/feeds/{}/items' => ['DELETE', 'GET', 'POST'],
    '/api/feeds/{}/items/{}' => ['GET', 'PATCH'],
    '/api/feeds/{}/ungroup' => ['POST'],
    '/api/health' => ['GET'],
    '/api/image/collection/{}/items/{}.{}' => ['GET'],
    '/api/image/public/{}.{}' => ['GET'],
    '/api/image/{}.{}' => ['GET'],
    '/api/licenses' => ['GET'],
    '/api/media' => ['GET', 'POST'],
    '/api/media/batch/collections' => ['POST'],
    '/api/media/batch/delete' => ['POST'],
    '/api/media/batch/tags' => ['POST'],
    '/api/media/batch/visibility' => ['POST'],
    '/api/media/collection/{}/items/{}.{}' => ['GET'],
    '/api/media/public/{}.{}' => ['GET'],
    '/api/media/public/{}/thumbnail' => ['GET'],
    '/api/media/{}' => ['DELETE', 'GET', 'PATCH'],
    '/api/media/{}.{}' => ['GET'],
    '/api/notifications' => ['GET'],
    '/api/notifications/mark-all-read' => ['POST'],
    '/api/notifications/unread-count' => ['GET'],
    '/api/notifications/{}/read' => ['POST'],
    '/api/public/user/{}/status' => ['GET'],
    '/api/settings' => ['GET', 'POST'],
    '/api/settings/customization/logo' => ['POST'],
    '/api/settings/global' => ['GET'],
    '/api/settings/public' => ['GET'],
    '/api/share/{}/expiration' => ['PUT'],
    '/api/share/{}/password' => ['PUT'],
    '/api/share/{}/publish' => ['PUT'],
    '/api/share/{}/unlock' => ['POST'],
    '/api/share/{}/unpublish' => ['PUT'],
    '/api/shares' => ['GET'],
    '/api/sse/token' => ['GET'],
    '/api/storage/cache' => ['DELETE'],
    '/api/storage/usage' => ['GET'],
    '/api/tags' => ['GET', 'POST'],
    '/api/tags/move' => ['PATCH'],
    '/api/tags/{}' => ['DELETE', 'GET'],
    '/api/upload/chunked' => ['POST'],
    '/api/upload/chunked/{}' => ['DELETE', 'GET'],
    '/api/upload/chunked/{}/{}' => ['PUT'],
    '/api/user' => ['GET'],
    '/api/user/api-keys' => ['GET', 'POST'],
    '/api/user/api-keys/{}' => ['DELETE'],
    '/api/user/change-password' => ['POST'],
    '/api/user/preferences' => ['GET', 'PATCH'],
    '/api/user/profile' => ['PATCH'],
    '/api/user/role' => ['DELETE', 'POST'],
    '/api/user/sharex-config' => ['POST'],
    '/api/user/status' => ['PATCH'],
    '/api/user/{}' => ['DELETE'],
    '/api/users/{}' => ['GET'],
    '/api/{type}/{}/bookmark' => ['DELETE', 'POST'],
    '/api/{type}/{}/bookmark/status' => ['GET'],
    '/api/{type}/{}/bookmarkers' => ['GET'],
    '/api/{type}/{}/comments' => ['GET', 'POST'],
    '/api/{type}/{}/comments/{}' => ['DELETE', 'PATCH'],
    '/api/{type}/{}/shares' => ['GET', 'POST'],
    '/api/{type}/{}/tags' => ['GET'],
    '/api/{type}/{}/tags/{}' => ['DELETE', 'POST'],
    '/c/{}' => ['GET'],
    '/i/{}' => ['GET'],
    '/v/{}' => ['GET'],
  ];

  #[Test]
  public function itLoadsExactlyThePinnedRoutes(): void {
    $differences = self::differences($this->routes());

    self::assertSame([], $differences, \implode("\n", $differences));
  }

  #[Test]
  public function aFeedItemIsReadByItsResourceAndMovedByItsOwnId(): void {
    $paths = [];

    foreach ($this->routes()->all() as $route) {
      if (\str_starts_with($route->getPath(), '/api/feeds/{') && \str_contains($route->getPath(), '/items/{')) {
        $paths[\implode('|', $route->getMethods())] = $route->getPath();
      }
    }

    self::assertEquals([
      'GET' => '/api/feeds/{feedId}/items/{resourceId}',
      'PATCH' => '/api/feeds/{feedId}/items/{itemId}',
    ], $paths);
  }

  #[Test]
  public function noRoutePathNamesResources(): void {
    $paths = \array_map(static fn (Route $route): string => $route->getPath(), $this->routes()->all());

    self::assertSame([], \array_values(\array_filter(
      $paths,
      static fn (string $path): bool => \str_contains($path, 'resources'),
    )));
  }

  /**
   * @param \Closure(RouteCollection): void $change
   * @param list<string> $expected
   */
  #[Test]
  #[DataProvider('changes')]
  public function itNamesEveryDifference(\Closure $change, array $expected): void {
    $routes = $this->routes();
    $before = self::differences($routes);
    $change($routes);

    self::assertSame($expected, \array_values(\array_diff(self::differences($routes), $before)));
  }

  /**
   * @return iterable<string, array{\Closure(RouteCollection): void, list<string>}>
   */
  public static function changes(): iterable {
    yield 'changed path' => [
      static function (RouteCollection $routes): void {
        self::named($routes, '/api/health')->setPath('/api/alive');
      },
      ['missing: GET /api/health', 'extra: GET /api/alive'],
    ];

    yield 'changed methods' => [
      static function (RouteCollection $routes): void {
        self::named($routes, '/api/external/upload')->setMethods(['POST']);
      },
      ['missing: PUT /api/external/upload'],
    ];

    yield 'removed route' => [
      static function (RouteCollection $routes): void {
        foreach ($routes->all() as $name => $route) {
          if ($route->getPath() === '/i/{code}') {
            $routes->remove($name);
          }
        }
      },
      ['missing: GET /i/{}'],
    ];

    yield 'second endpoint' => [
      static function (RouteCollection $routes): void {
        $routes->add('second', new Route('/api/health', methods: ['GET']));
      },
      ['twice: GET /api/health'],
    ];

    yield 'unpinned route' => [
      static function (RouteCollection $routes): void {
        $routes->add('unpinned', new Route('/api/unpinned', methods: ['GET']));
      },
      ['extra: GET /api/unpinned'],
    ];
  }

  private static function named(RouteCollection $routes, string $path): Route {
    foreach ($routes->all() as $route) {
      if ($route->getPath() === $path) {
        return $route;
      }
    }

    self::fail('No route has the path ' . $path);
  }

  private function routes(): RouteCollection {
    $router = static::getContainer()->get(RouterInterface::class);
    self::assertInstanceOf(RouterInterface::class, $router);

    return $router->getRouteCollection();
  }

  /**
   * @return list<string>
   */
  private static function differences(RouteCollection $routes): array {
    $loaded = [];
    $differences = [];

    foreach ($routes->all() as $route) {
      $path = (string) \preg_replace('#\{(?!type\})[^}]*\}#', '{}', $route->getPath());

      if (!\str_starts_with($path, '/api/') && !\in_array($path, self::Outside, true)) {
        continue;
      }

      foreach ($route->getMethods() as $method) {
        $endpoint = $method . ' ' . $path;

        if (isset($loaded[$endpoint])) {
          $differences[] = 'twice: ' . $endpoint;
        }

        $loaded[$endpoint] = true;
      }
    }

    $pinned = [];

    foreach (self::Routes as $path => $methods) {
      foreach ($methods as $method) {
        $pinned[$method . ' ' . $path] = true;
      }
    }

    foreach (\array_keys(\array_diff_key($pinned, $loaded)) as $endpoint) {
      $differences[] = 'missing: ' . $endpoint;
    }

    foreach (\array_keys(\array_diff_key($loaded, $pinned)) as $endpoint) {
      $differences[] = 'extra: ' . $endpoint;
    }

    return $differences;
  }
}
