import { z } from 'zod';

import { SortOrder } from '@slink/lib/enum/SortOrder';

import { isObject } from '@slink/utils/object/deepMerge';

import {
  type ViewModeSettingsKey,
  defaultViewModes,
  locale,
  mode,
  supportedViewModes,
  theme,
} from './Settings.enums';

const limits = { standard: 12, compact: 10, tags: 100 } as const;

function section<T extends Record<string, z.ZodType>>(shape: T) {
  return z.preprocess(
    (value) => (isObject(value) ? value : {}),
    z.object(shape),
  );
}

const flags = z
  .record(z.string(), z.boolean().optional().catch(undefined))
  .catch({})
  .transform((values) => {
    const result: Record<string, boolean> = {};
    for (const [key, value] of Object.entries(values)) {
      if (value !== undefined) result[key] = value;
    }
    return result;
  });

const size = z.int().positive();

function table<Column extends string>(
  pageSize: number,
  columns: Record<Column, boolean>,
  validation = size,
  renamed: Record<string, NoInfer<Column>> = {},
) {
  return section({
    pageSize: validation.catch(pageSize),
    columnVisibility: flags.transform((values) => {
      const visibility: Record<string, boolean> = { ...columns };
      for (const [key, value] of Object.entries(values)) {
        const current = renamed[key];
        if (current === undefined) visibility[key] = value;
        else visibility[current] = values[current] ?? value;
      }
      return visibility;
    }),
  });
}

function view(key: ViewModeSettingsKey) {
  return z.enum(supportedViewModes[key]).catch(defaultViewModes[key]);
}

const schema = z.object({
  mode,
  theme,
  locale,
  sidebar: section({ expanded: z.boolean().catch(true) }),
  navigation: section({ expandedGroups: flags }),
  userAdmin: section({ viewMode: view('userAdmin') }),
  table: section({
    users: table(limits.standard, {
      displayName: true,
      username: true,
      status: true,
      roles: true,
    }),
    tags: table(
      limits.compact,
      {
        name: true,
        resourceCount: true,
        children: true,
      },
      size.max(limits.tags),
      { imageCount: 'resourceCount' },
    ),
    history: table(limits.standard, {
      fileName: true,
      mimeType: true,
      dimensions: true,
      size: true,
      isPublic: true,
      views: true,
      createdAt: true,
      tagsCollections: true,
    }),
    collections: table(limits.standard, {
      name: true,
      itemCount: true,
      description: true,
      createdAt: true,
    }),
    shares: table(limits.compact, {
      shareable: true,
      attributes: true,
      expires: true,
      createdAt: true,
    }),
  }),
  history: section({ viewMode: view('history') }),
  explore: section({ viewMode: view('explore') }),
  tags: section({ viewMode: view('tags') }),
  share: section({
    format: z
      .enum(['direct', 'markdown', 'bbcode', 'html', 'image'])
      .catch('direct'),
  }),
  comment: section({ sortOrder: z.enum(SortOrder).catch(SortOrder.Asc) }),
  uploadOptions: section({ expanded: z.boolean().catch(false) }),
  banners: section({ hideExifKeptNotice: z.boolean().catch(false) }),
  collections: section({
    viewMode: view('collections'),
    pageSize: size.catch(limits.standard),
    loadStrategy: z.enum(['load_more', 'infinite_scroll']).catch('load_more'),
  }),
  bookmarks: section({ viewMode: view('bookmarks') }),
});

export type Settings = z.output<typeof schema>;
export type SettingsKey = keyof Settings;
export const settingsKeys = schema.keyof().options;
export const defaultSettings = schema.parse({});
export const fields: { [K in SettingsKey]: z.ZodType<Settings[K]> } =
  schema.shape;
