import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';
const ITEM_COUNT = 6;
const ROUNDS = 12;

type CollectionItem = { id: string; position: number };
type Move = { item: string; before: string };

function place(order: string[], { item, before }: Move): string[] {
  const rest = order.filter((id) => id !== item);
  const index = rest.indexOf(before);

  return [...rest.slice(0, index), item, ...rest.slice(index)];
}

async function reorder(
  token: string,
  collectionId: string,
  { item, before }: Move,
): Promise<number> {
  const response = await fetch(
    `${API_URL}/api/feeds/${collectionId}/items/${item}`,
    {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${token}`,
      },
      body: JSON.stringify({ before }),
    },
  );

  return response.status;
}

async function listItems(
  token: string,
  collectionId: string,
): Promise<CollectionItem[]> {
  const response = await fetch(`${API_URL}/api/feeds/${collectionId}/items`, {
    headers: { Authorization: `Bearer ${token}` },
  });
  const body: { data: CollectionItem[] } = await response.json();

  return body.data.sort((left, right) => right.position - left.position);
}

test.describe('Concurrent collection reorder', () => {
  test('parallel reorders answer 204 or 409 and leave distinct positions that match the successful moves', async () => {
    const api = await provisionUser(unique('reorder'));
    const collectionId = await api.content.createCollection({
      name: 'concurrent-reorder',
    });

    for (let index = 0; index < ITEM_COUNT; index++) {
      const imageId = await api.content.uploadImage();
      await api.content.addMediaToCollection(collectionId, imageId);
    }
    let order = (await listItems(api.token, collectionId)).map(({ id }) => id);

    for (let round = 0; round < ROUNDS; round++) {
      const target = round % (ITEM_COUNT - 2);
      const first = { item: order[ITEM_COUNT - 1], before: order[target] };
      const second = { item: order[ITEM_COUNT - 2], before: order[target] };

      const statuses = await Promise.all([
        reorder(api.token, collectionId, first),
        reorder(api.token, collectionId, second),
      ]);

      for (const status of statuses) {
        expect([204, 409], `round ${round}`).toContain(status);
      }
      expect(statuses, `round ${round}`).toContain(204);

      const succeeded = [first, second].filter(
        (_, index) => statuses[index] === 204,
      );
      const serial = [succeeded, succeeded.toReversed()].map((moves) =>
        moves.reduce(place, order),
      );

      const items = await listItems(api.token, collectionId);
      const positions = items.map((item) => item.position);

      expect(new Set(positions).size, `round ${round}`).toBe(ITEM_COUNT);
      order = items.map((item) => item.id);
      expect(serial, `round ${round}`).toContainEqual(order);
    }
  });
});
