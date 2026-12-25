/** Name of the browser tab. React moves the element to the document head. */
export default function PageTitle({ title }: { title: string }) {
  return <title>{`${title} · Signalist`}</title>;
}
