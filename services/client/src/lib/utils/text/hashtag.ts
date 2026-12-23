export function hasHashtags(text: string): boolean {
  if (!text) return false;
  return /#[a-zA-Z0-9_]+/.test(text);
}

export function createHashtagSearchQuery(hashtag: string): string {
  if (!hashtag) return '';
  return `#${hashtag}`;
}

export function createHashtagSearchUrl(hashtag: string): string {
  const searchQuery = createHashtagSearchQuery(hashtag);
  return `/explore?search=${encodeURIComponent(searchQuery)}&searchBy=hashtag`;
}
