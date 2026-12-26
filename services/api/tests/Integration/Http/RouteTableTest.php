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
final class RouteTableTest extends HttpTestCase {
  private const array Outside = ['short_url_redirect', 'short_url_collection_redirect'];

  private const array Routes = [
    'admin_delete_image' => ['/api/admin/image/{id}', ['DELETE']],
    'admin_update_image' => ['/api/admin/image/{id}', ['PATCH']],
    'admin_get_oauth_providers' => ['/api/admin/oauth/providers', ['GET']],
    'admin_create_oauth_provider' => ['/api/admin/oauth/providers', ['POST']],
    'admin_move_oauth_provider' => ['/api/admin/oauth/providers/sort-order', ['PATCH']],
    'admin_delete_oauth_provider' => ['/api/admin/oauth/providers/{id}', ['DELETE']],
    'admin_update_oauth_provider' => ['/api/admin/oauth/providers/{id}', ['PUT']],
    'get_image_analytics' => ['/api/analytics/image', ['GET']],
    'get_user_analytics' => ['/api/analytics/user', ['GET']],
    'auth_user' => ['/api/auth/login', ['POST']],
    'logout' => ['/api/auth/logout', ['POST']],
    'refresh_token' => ['/api/auth/refresh', ['POST']],
    'signup_user' => ['/api/auth/signup', ['POST']],
    'auth_sso_authorize' => ['/api/auth/sso/authorize', ['POST']],
    'auth_sso_link' => ['/api/auth/sso/link', ['POST']],
    'auth_sso_providers' => ['/api/auth/sso/providers', ['GET']],
    'auth_sso_token' => ['/api/auth/sso/token', ['POST']],
    'get_user_bookmarks' => ['/api/bookmarks', ['GET']],
    'get_user_bookmarks_exists' => ['/api/bookmarks/exists', ['GET']],
    'get_branding_logo' => ['/api/branding/logo', ['GET']],
    'delete_collection' => ['/api/collection', ['DELETE']],
    'update_collection' => ['/api/collection', ['PATCH']],
    'create_collection' => ['/api/collection', ['POST']],
    'reorder_collection_items' => ['/api/collection/items/order', ['PATCH']],
    'get_shared_collection' => ['/api/collection/{id}', ['GET']],
    'get_collection_cover' => ['/api/collection/{id}/cover', ['GET']],
    'download_collection' => ['/api/collection/{id}/download', ['GET']],
    'get_shared_collection_items' => ['/api/collection/{id}/items', ['GET']],
    'get_collection_items_exists' => ['/api/collection/{id}/items/exists', ['GET']],
    'remove_item_from_collection' => ['/api/collection/{id}/items/{itemId}', ['DELETE']],
    'add_item_to_collection' => ['/api/collection/{id}/items/{itemId}', ['POST']],
    'share_collection' => ['/api/collection/{id}/share', ['POST']],
    'get_user_collections' => ['/api/collections', ['GET']],
    'get_user_collections_exists' => ['/api/collections/exists', ['GET']],
    'get_feed_items' => ['/api/feeds/{feed}/items', ['GET']],
    'add_feed_items' => ['/api/feeds/{feed}/items', ['POST']],
    'remove_feed_items' => ['/api/feeds/{feed}/items', ['DELETE']],
    'move_feed_item' => ['/api/feeds/{feed}/items/{item}', ['PATCH']],
    'delete_comment' => ['/api/comment/{commentId}', ['DELETE']],
    'update_comment' => ['/api/comment/{commentId}', ['PATCH']],
    'external_upload' => ['/api/external/upload', ['POST', 'PUT']],
    'health_check' => ['/api/health', ['GET']],
    'get_collection_scoped_image_content' => ['/api/image/collection/{collectionId}/items/{itemId}.{ext}', ['GET']],
    'get_public_image_content' => ['/api/image/public/{id}.{ext}', ['GET']],
    'get_public_image_thumbnail' => ['/api/image/public/{id}/thumbnail', ['GET']],
    'delete_image' => ['/api/image/{id}', ['DELETE']],
    'update_image' => ['/api/image/{id}', ['PATCH']],
    'get_image' => ['/api/image/{id}.{ext}', ['GET']],
    'get_image_by_id' => ['/api/image/{id}/detail', ['GET']],
    'get_public_image_by_id' => ['/api/image/{id}/public', ['GET']],
    'share_image' => ['/api/image/{id}/share', ['POST']],
    'remove_bookmark' => ['/api/image/{id}/bookmark', ['DELETE']],
    'add_bookmark' => ['/api/image/{id}/bookmark', ['POST']],
    'get_bookmark_status' => ['/api/image/{id}/bookmark/status', ['GET']],
    'get_image_bookmarkers' => ['/api/image/{id}/bookmarkers', ['GET']],
    'get_comments' => ['/api/image/{id}/comments', ['GET']],
    'create_comment' => ['/api/image/{id}/comments', ['POST']],
    'remove_resource_bookmark' => ['/api/{type}/{id}/bookmark', ['DELETE']],
    'add_resource_bookmark' => ['/api/{type}/{id}/bookmark', ['POST']],
    'get_resource_bookmark_status' => ['/api/{type}/{id}/bookmark/status', ['GET']],
    'get_resource_bookmarkers' => ['/api/{type}/{id}/bookmarkers', ['GET']],
    'get_resource_comments' => ['/api/{type}/{id}/comments', ['GET']],
    'create_resource_comment' => ['/api/{type}/{id}/comments', ['POST']],
    'get_image_list' => ['/api/images', ['GET']],
    'batch_reassign_images' => ['/api/images/batch', ['PUT']],
    'batch_delete_images' => ['/api/images/batch-delete', ['DELETE']],
    'get_image_list_by_id' => ['/api/images/by-id', ['GET']],
    'get_image_list_exists' => ['/api/images/exists', ['GET']],
    'get_image_history' => ['/api/images/history', ['GET']],
    'get_media_list' => ['/api/media', ['GET']],
    'get_media' => ['/api/media/{id}', ['GET']],
    'get_image_history_exists' => ['/api/images/history/exists', ['GET']],
    'get_image_tags' => ['/api/images/{imageId}/tags', ['GET']],
    'untag_image' => ['/api/images/{imageId}/tags/{tagId}', ['DELETE']],
    'tag_image' => ['/api/images/{imageId}/tags/{tagId}', ['POST']],
    'get_licenses' => ['/api/licenses', ['GET']],
    'get_notifications' => ['/api/notifications', ['GET']],
    'get_notifications_exists' => ['/api/notifications/exists', ['GET']],
    'mark_all_notifications_read' => ['/api/notifications/mark-all-read', ['POST']],
    'get_unread_count' => ['/api/notifications/unread-count', ['GET']],
    'mark_notification_read' => ['/api/notifications/{notificationId}/read', ['POST']],
    'check_user_status' => ['/api/public/user/{id}/status', ['GET']],
    'ui_http_rest_settings_retrievesettings__invoke' => ['/api/settings', ['GET']],
    'ui_http_rest_settings_savesettings__invoke' => ['/api/settings', ['POST']],
    'ui_http_rest_settings_uploadbrandinglogo__invoke' => ['/api/settings/customization/logo', ['POST']],
    'ui_http_rest_settings_retrieveapplicationsettings__invoke' => ['/api/settings/global', ['GET']],
    'ui_http_rest_settings_retrievepublicapplicationsettings__invoke' => ['/api/settings/public', ['GET']],
    'set_share_expiration' => ['/api/share/{id}/expiration', ['PUT']],
    'set_share_password' => ['/api/share/{id}/password', ['PUT']],
    'publish_share' => ['/api/share/{id}/publish', ['PUT']],
    'unlock_share' => ['/api/share/{id}/unlock', ['POST']],
    'unpublish_share' => ['/api/share/{id}/unpublish', ['PUT']],
    'list_shares' => ['/api/shares', ['GET']],
    'list_shares_exists' => ['/api/shares/exists', ['GET']],
    'get_sse_token' => ['/api/sse/token', ['GET']],
    'ui_http_rest_storage_clearcache__invoke' => ['/api/storage/cache', ['DELETE']],
    'ui_http_rest_storage_getstorageusage__invoke' => ['/api/storage/usage', ['GET']],
    'get_tag_list' => ['/api/tags', ['GET']],
    'create_tag' => ['/api/tags', ['POST']],
    'get_tag_list_exists' => ['/api/tags/exists', ['GET']],
    'move_tag' => ['/api/tags/move', ['PATCH']],
    'delete_tag' => ['/api/tags/{id}', ['DELETE']],
    'get_tag_by_id' => ['/api/tags/{id}', ['GET']],
    'upload_image' => ['/api/upload', ['POST', 'PUT']],
    'init_chunked_upload' => ['/api/upload/chunked', ['POST']],
    'abort_chunked_upload' => ['/api/upload/chunked/{uploadId}', ['DELETE']],
    'chunked_upload_status' => ['/api/upload/chunked/{uploadId}', ['GET']],
    'upload_chunk' => ['/api/upload/chunked/{uploadId}/{index}', ['PUT']],
    'authenticated_user' => ['/api/user', ['GET']],
    'get_api_keys' => ['/api/user/api-keys', ['GET']],
    'create_api_key' => ['/api/user/api-keys', ['POST']],
    'revoke_api_key' => ['/api/user/api-keys/{keyId}', ['DELETE']],
    'user_change_password' => ['/api/user/change-password', ['POST']],
    'get_user_preferences' => ['/api/user/preferences', ['GET']],
    'update_user_preferences' => ['/api/user/preferences', ['PATCH']],
    'update_user_profile' => ['/api/user/profile', ['PATCH']],
    'user_revoke_role' => ['/api/user/role', ['DELETE']],
    'user_grant_role' => ['/api/user/role', ['POST']],
    'get_sharex_config' => ['/api/user/sharex-config', ['POST']],
    'change_user_status' => ['/api/user/status', ['PATCH']],
    'purge_user' => ['/api/user/{id}', ['DELETE']],
    'get_user_list' => ['/api/users/{page}', ['GET']],
    'short_url_collection_redirect' => ['/c/{code}', ['GET']],
    'short_url_redirect' => ['/i/{code}', ['GET']],
  ];

  #[Test]
  public function itLoadsExactlyThePinnedRoutes(): void {
    $differences = self::differences($this->routes());

    self::assertSame([], $differences, \implode("\n", $differences));
  }

  /**
   * @param \Closure(RouteCollection): void $change
   * @param list<string> $expected
   */
  #[Test]
  #[DataProvider('changes')]
  public function itNamesEveryDifference(\Closure $change, array $expected): void {
    $routes = $this->routes();
    $change($routes);

    self::assertSame($expected, self::differences($routes));
  }

  /**
   * @return iterable<string, array{\Closure(RouteCollection): void, list<string>}>
   */
  public static function changes(): iterable {
    yield 'changed path' => [
      static function (RouteCollection $routes): void {
        $routes->get('upload_image')?->setPath('/api/media');
      },
      ['changed path: upload_image /api/upload -> /api/media'],
    ];

    yield 'changed methods' => [
      static function (RouteCollection $routes): void {
        $routes->get('external_upload')?->setMethods(['POST']);
      },
      ['changed methods: external_upload POST|PUT -> POST'],
    ];

    yield 'removed route' => [
      static function (RouteCollection $routes): void {
        $routes->remove('short_url_redirect');
      },
      ['missing: short_url_redirect /i/{code}'],
    ];

    yield 'unpinned route' => [
      static function (RouteCollection $routes): void {
        $routes->add('unpinned', new Route('/api/unpinned', methods: ['GET']));
      },
      ['extra: unpinned /api/unpinned'],
    ];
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

    foreach ($routes->all() as $name => $route) {
      if (!\str_starts_with($route->getPath(), '/api/') && !\in_array($name, self::Outside, true)) {
        continue;
      }

      $methods = $route->getMethods();
      \sort($methods);
      $loaded[$name] = [$route->getPath(), $methods];
    }

    $differences = [];

    foreach (self::Routes as $name => [$path, $methods]) {
      if (!isset($loaded[$name])) {
        $differences[] = \sprintf('missing: %s %s', $name, $path);
        continue;
      }

      [$loadedPath, $loadedMethods] = $loaded[$name];

      if ($loadedPath !== $path) {
        $differences[] = \sprintf('changed path: %s %s -> %s', $name, $path, $loadedPath);
      }

      if ($loadedMethods !== $methods) {
        $differences[] = \sprintf('changed methods: %s %s -> %s', $name, \implode('|', $methods), \implode('|', $loadedMethods));
      }
    }

    foreach (\array_diff_key($loaded, self::Routes) as $name => [$path]) {
      $differences[] = \sprintf('extra: %s %s', $name, $path);
    }

    return $differences;
  }
}
