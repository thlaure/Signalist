/** People type "example.com": add the scheme. Returns null when it cannot be a web address. */
export function normalizeSourceUrl(input: string): string | null {
  const value = input.trim();
  const candidate = /^[a-z][a-z\d+.-]*:\/\//i.test(value)
    ? value
    : `https://${value}`;

  try {
    const { protocol, hostname } = new URL(candidate);
    const isWebAddress = protocol === 'https:' || protocol === 'http:';

    return isWebAddress && hostname.includes('.') ? candidate : null;
  } catch {
    return null;
  }
}
