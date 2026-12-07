import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';

const DENIED_STATUS = 400;
const DENIED_TITLE = 'Slink.Tag.Domain.Exception.TagAccessDeniedException';

const deniedTitle = (data: unknown) =>
  (data as { error?: { title?: string } })?.error?.title;

const branchOf = async (api: ApiClient, id: string) => {
  const tree = await api.content.getTagTree();
  const root = tree.find((tag) => tag.id === id);

  return {
    path: root?.path,
    children: (root?.children ?? []).map((child) => child.id),
  };
};

test.describe('Tag parent access', () => {
  test('refuses a child under a tag the caller does not own', async ({
    actor,
  }) => {
    const owner = await actor('owner');
    const nonOwner = await actor('nonowner');
    const parentName = `parent${Date.now()}`;
    const parentId = await owner.content.createTag(parentName);
    const before = await branchOf(owner, parentId);

    const { status, data } = await nonOwner.content.postTag({
      name: `stray${Date.now()}`,
      parentId,
    });

    expect(status).toBe(DENIED_STATUS);
    expect(deniedTitle(data)).toBe(DENIED_TITLE);
    expect(await branchOf(owner, parentId)).toEqual(before);
    expect(before).toEqual({ path: `#${parentName}`, children: [] });
  });

  test('refuses moving an own tag under a tag the caller does not own', async ({
    actor,
  }) => {
    const owner = await actor('owner');
    const nonOwner = await actor('nonowner');
    const parentName = `parent${Date.now()}`;
    const strayName = `stray${Date.now()}`;
    const parentId = await owner.content.createTag(parentName);
    const strayId = await nonOwner.content.createTag(strayName);
    const before = await branchOf(owner, parentId);

    const { status, data } = await nonOwner.content.moveTag(strayId, parentId);

    expect(status).toBe(DENIED_STATUS);
    expect(deniedTitle(data)).toBe(DENIED_TITLE);
    expect(await branchOf(owner, parentId)).toEqual(before);
    expect(before).toEqual({ path: `#${parentName}`, children: [] });
    expect((await nonOwner.content.getTag(strayId)).path).toBe(`#${strayName}`);
  });
});
