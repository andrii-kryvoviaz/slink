import { createContext } from 'svelte';

import type {
  CollectionResponse,
  ImageListingItem,
  UserListingItem,
} from '@slink/api/Response';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import type { Store } from './store.svelte';

export { Store } from './store.svelte';

export const [images, setImages] = createContext<Store<ImageListingItem>>();
export const [users, setUsers] = createContext<Store<UserListingItem>>();
export const [tags, setTags] = createContext<Store<Tag>>();
export const [collections, setCollections] =
  createContext<Store<CollectionResponse>>();
