import type { Page, Route } from '@playwright/test';

type Target = Parameters<Page['route']>[0];
type Answer = (route: Route) => Promise<void>;
type Options = { fetched?: boolean; every?: boolean };

export type Gate = {
  started: Promise<Route>;
  release: (answer?: Answer) => void;
};

const pass: Answer = (route) => route.fallback();

export async function gate(
  page: Page,
  url: Target,
  method?: string,
  { fetched = false, every = false }: Options = {},
): Promise<Gate> {
  const started = Promise.withResolvers<Route>();
  const released = Promise.withResolvers<Answer | undefined>();
  let done = false;

  await page.route(url, async (route) => {
    if (done) return pass(route);
    if (method && route.request().method() !== method) return pass(route);
    done = !every;
    let settle = pass;
    if (fetched) {
      const response = await route.fetch();
      settle = (held) => held.fulfill({ response });
    }
    started.resolve(route);
    const answer = (await released.promise) ?? settle;
    return answer(route);
  });

  return {
    started: started.promise,
    release: (answer) => {
      done = true;
      released.resolve(answer);
    },
  };
}
