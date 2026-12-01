import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

export type ImageDetailsResponse = {
  id: string;
  fileName: string;
  description: string;
  alt: string;
  isPublic: boolean;
  createdAt: string;
  updatedAt: string;
  mimeType: string;
  size: number;
  width: number;
  height: number;
  views: number;
  src: string;
  supportsResize: boolean;
  supportsFormatConversion: boolean;
  isAnimated: boolean;
  bookmarkCount: number;
  license: string | null;
  collections?: CollectionReference[];
};
