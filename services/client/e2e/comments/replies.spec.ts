import { expect, test } from '../fixtures/auth.fixture';

test.describe('Comment replies', () => {
  test('refuses a reply that references a comment on another image', async ({
    actor,
  }) => {
    const owner = await actor('owner');
    const nonOwner = await actor('nonOwner');

    const hiddenId = await owner.content.uploadImage({ isPublic: false });
    const commentId = await owner.content.createComment(
      hiddenId,
      `Private note ${Date.now()}`,
    );
    const imageId = await nonOwner.content.uploadImage({ isPublic: false });

    await expect(
      nonOwner.content.createReply(imageId, commentId, 'Quoting a note'),
    ).rejects.toThrow(/failed: 400/);
  });

  test('accepts a reply to a comment on the same image', async ({ actor }) => {
    const owner = await actor('owner');
    const nonOwner = await actor('nonOwner');

    const imageId = await owner.content.uploadImage({ isPublic: true });
    const commentId = await owner.content.createComment(
      imageId,
      `Public note ${Date.now()}`,
    );

    const replyId = await nonOwner.content.createReply(
      imageId,
      commentId,
      'Replying to the note',
    );

    expect(replyId).toEqual(expect.any(String));
  });
});
