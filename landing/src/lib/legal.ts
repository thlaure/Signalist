/** Who runs this site. Set when it is built, never written in the repository. */
export const legal = {
  name: import.meta.env.PUBLIC_LEGAL_NAME,
  address: import.meta.env.PUBLIC_LEGAL_ADDRESS,
  contact: import.meta.env.PUBLIC_CONTACT_EMAIL,
  /** Name, address and phone number of the company that hosts the data. */
  host: import.meta.env.PUBLIC_LEGAL_HOST,
  mailProvider: import.meta.env.PUBLIC_LEGAL_MAIL_PROVIDER,
  /** For example "30 days". */
  backups: import.meta.env.PUBLIC_LEGAL_BACKUPS,
} as Record<'name' | 'address' | 'contact' | 'host' | 'mailProvider' | 'backups', string | undefined>;

export const isLegalComplete = Object.values(legal).every(Boolean);
