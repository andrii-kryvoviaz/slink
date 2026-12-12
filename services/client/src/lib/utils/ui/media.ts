import { MediaQuery } from 'svelte/reactivity';

const queries = {
  xs: new MediaQuery('(min-width: 480px)'),
  sm: new MediaQuery('(min-width: 640px)'),
  md: new MediaQuery('(min-width: 768px)'),
  lg: new MediaQuery('(min-width: 1024px)'),
  xl: new MediaQuery('(min-width: 1280px)'),
  '2xl': new MediaQuery('(min-width: 1536px)'),
  '3xl': new MediaQuery('(min-width: 1920px)'),
} as const;

export const media = {
  get xs() {
    return queries.xs.current;
  },
  get sm() {
    return queries.sm.current;
  },
  get md() {
    return queries.md.current;
  },
  get lg() {
    return queries.lg.current;
  },
  get xl() {
    return queries.xl.current;
  },
  get '2xl'() {
    return queries['2xl'].current;
  },
  get '3xl'() {
    return queries['3xl'].current;
  },
} satisfies Readonly<Record<keyof typeof queries, boolean>>;
