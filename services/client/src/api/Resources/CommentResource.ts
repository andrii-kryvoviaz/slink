import { AbstractResource } from '@slink/api/AbstractResource';
import { item, listing } from '@slink/api/Response/Comment/CommentResponse';

const limits = { comments: 20 } as const;

export class CommentResource extends AbstractResource {
  public getComments(
    imageId: string,
    page: number = 1,
    limit: number = limits.comments,
  ) {
    return this.get(`/media/${imageId}/comments`, {
      query: { page, limit },
      response: listing,
      invalid: 'Invalid comment listing',
    });
  }

  public createComment(
    imageId: string,
    content: string,
    referencedCommentId?: string,
  ) {
    return this.post(`/media/${imageId}/comments`, {
      json: {
        content,
        ...(referencedCommentId && { referencedCommentId }),
      },
      response: item,
      invalid: 'Invalid comment response',
    });
  }

  public async updateComment(
    imageId: string,
    commentId: string,
    content: string,
  ): Promise<void> {
    await this.patch(`/media/${imageId}/comments/${commentId}`, {
      json: { content },
    });
  }

  public async deleteComment(
    imageId: string,
    commentId: string,
  ): Promise<void> {
    await this.delete(`/media/${imageId}/comments/${commentId}`);
  }
}
