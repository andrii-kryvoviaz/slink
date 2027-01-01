import { AbstractResource } from '@slink/api/AbstractResource';
import { item, listing } from '@slink/api/Response/Comment/CommentResponse';

const limits = { comments: 20 } as const;

export class CommentResource extends AbstractResource {
  public getComments(
    mediaId: string,
    page: number = 1,
    limit: number = limits.comments,
  ) {
    return this.get(`/media/${mediaId}/comments`, {
      query: { page, limit },
      response: listing,
      invalid: 'Invalid comment listing',
    });
  }

  public createComment(
    mediaId: string,
    content: string,
    referencedCommentId?: string,
  ) {
    return this.post(`/media/${mediaId}/comments`, {
      json: {
        content,
        ...(referencedCommentId && { referencedCommentId }),
      },
      response: item,
      invalid: 'Invalid comment response',
    });
  }

  public async updateComment(
    mediaId: string,
    commentId: string,
    content: string,
  ): Promise<void> {
    await this.patch(`/media/${mediaId}/comments/${commentId}`, {
      json: { content },
    });
  }

  public async deleteComment(
    mediaId: string,
    commentId: string,
  ): Promise<void> {
    await this.delete(`/media/${mediaId}/comments/${commentId}`);
  }
}
