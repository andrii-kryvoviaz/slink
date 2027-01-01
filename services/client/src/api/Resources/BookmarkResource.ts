import { AbstractResource, type Page } from '@slink/api/AbstractResource';
import {
  type BookmarkStatusResponse,
  bookmarked,
  bookmarkers,
  bookmarks,
  removed,
} from '@slink/api/Response/Bookmark/BookmarkResponse';

export type BookmarkToggleResponse = BookmarkStatusResponse;

export class BookmarkResource extends AbstractResource {
  public addBookmark(id: string) {
    return this.post(`/media/${id}/bookmark`, { response: bookmarked });
  }

  public removeBookmark(id: string) {
    return this.delete(`/media/${id}/bookmark`, { response: removed });
  }

  public getBookmarkStatus(id: string) {
    return this.get(`/media/${id}/bookmark/status`, {
      response: bookmarked,
    });
  }

  public getUserBookmarks(page: Page) {
    return this.page('/bookmarks', page, bookmarks);
  }

  public getMediaBookmarkers(id: string, page: Page) {
    return this.page(`/media/${id}/bookmarkers`, page, bookmarkers);
  }
}
