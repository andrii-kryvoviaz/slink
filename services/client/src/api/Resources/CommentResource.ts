import { AbstractResource } from '@slink/api/AbstractResource';
import { item, listing } from '@slink/api/Response/Comment/CommentResponse';

const limits = { comments: 20 } as const;

export class CommentResource extends AbstractResource {
  public getComments(
    imageId: string,
    page: number = 1,
    limit: number = limits.comments,
  ) {
    return this.get(`/image/${imageId}/comments`, {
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
    return this.post(`/image/${imageId}/comments`, {
      json: {
        content,
        ...(referencedCommentId && { referencedCommentId }),
      },
      response: item,
      invalid: 'Invalid comment response',
    });
  }

  public async updateComment(
    commentId: string,
    content: string,
  ): Promise<void> {
    await this.patch(`/comment/${commentId}`, {
      json: { content },
    });
  }

  public async deleteComment(commentId: string): Promise<void> {
    await this.delete(`/comment/${commentId}`);
  }
}
