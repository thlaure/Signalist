export const MAIL_STYLES = ['simple', 'band', 'cards'] as const;

export type MailStyle = (typeof MAIL_STYLES)[number];

export interface MailTheme {
  color: string;
  style: MailStyle;
  name: string;
  /** A data URI. */
  logo: string | null;
}

export const DEFAULT_THEME: MailTheme = {
  color: '#4f46e5',
  style: 'simple',
  name: '',
  logo: null,
};

export const MAIL_COLORS = {
  indigo: DEFAULT_THEME.color,
  blue: '#1d4ed8',
  green: '#047857',
  red: '#b91c1c',
  orange: '#c2410c',
  black: '#111827',
};

/** The size it has in the email, doubled for sharp screens. */
const LOGO_WIDTH = 440;
const LOGO_HEIGHT = 80;

/** Any image the browser reads becomes a small one: emails must stay light. */
export async function readLogo(file: File): Promise<string> {
  const image = await createImageBitmap(file);
  const scale = Math.min(1, LOGO_WIDTH / image.width, LOGO_HEIGHT / image.height);
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(image.width * scale));
  canvas.height = Math.max(1, Math.round(image.height * scale));
  canvas.getContext('2d')?.drawImage(image, 0, 0, canvas.width, canvas.height);

  return canvas.toDataURL('image/png');
}
