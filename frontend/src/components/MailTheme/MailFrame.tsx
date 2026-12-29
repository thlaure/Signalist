/** An email drawn by the server. The empty sandbox runs no script and follows no link. */
export default function MailFrame({ title, html }: { title: string; html: string }) {
  return (
    <iframe
      title={title}
      sandbox=""
      srcDoc={html}
      className="h-[640px] w-full rounded-xl border bg-white"
    />
  );
}
