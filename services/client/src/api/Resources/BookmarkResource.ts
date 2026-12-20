import { AbstractResource } from '@slink/api/AbstractResource';
import {
  type BookmarkStatusResponse,
  bookmarked,
  bookmarkers,
  bookmarks,
  removed,
} from '@slink/api/Response/Bookmark/BookmarkResponse';

export type BookmarkToggleResponse = BookmarkStatusResponse;

export class BookmarkResource extends AbstractResource {
  public addBookmark(imageId: string) {
    return this.post(`/image/${imageId}/bookmark`, { response: bookmarked });
  }

  public removeBookmark(imageId: string) {
    return this.delete(`/image/${imageId}/bookmark`, { response: removed });
  }

  public getBookmarkStatus(imageId: string) {
    return this.get(`/image/${imageId}/bookmark/status`, {
      response: bookmarked,
    });
  }

  public getUserBookmarks(limit: number = 10, cursor?: string) {
    const searchParams = new URLSearchParams({
      limit: limit.toString(),
    });

    if (cursor) {
      searchParams.append('cursor', cursor);
    }

    return this.get(`/bookmarks?${searchParams.toString()}`, {
      response: bookmarks,
    });
  }

  public getImageBookmarkers(
    imageId: string,
    limit: number = 10,
    cursor?: string,
  ) {
    const searchParams = new URLSearchParams({
      limit: limit.toString(),
    });

    if (cursor) {
      searchParams.append('cursor', cursor);
    }

    return this.get(
      `/image/${imageId}/bookmarkers?${searchParams.toString()}`,
      { response: bookmarkers },
    );
  }
}
