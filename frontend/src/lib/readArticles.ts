const MAX_READ = 500;

const readKey = (userId: string) => `signalist:read:${userId}`;

/** Addresses of the articles a person marked as read, on this device. */
export function readArticles(userId: string): string[] {
  try {
    const urls: unknown = JSON.parse(localStorage.getItem(readKey(userId)) ?? '[]');

    return Array.isArray(urls) ? urls : [];
  } catch {
    return [];
  }
}

/** The oldest marks go first when there are too many. */
export function toggleReadArticle(userId: string, url: string): void {
  const urls = readArticles(userId);
  const next = urls.includes(url)
    ? urls.filter((other) => other !== url)
    : [...urls, url].slice(-MAX_READ);

  try {
    localStorage.setItem(readKey(userId), JSON.stringify(next));
  } catch {
    // No room left on this device: the article stays unread.
  }
}
