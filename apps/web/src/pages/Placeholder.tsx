import { ButtonLink } from "../design/primitives";

export default function Placeholder({
  title, milestone, note,
}: { title: string; milestone: string; note: string }) {
  return (
    <section className="mx-auto max-w-shell px-5 py-24 lg:px-10">
      <h1 className="text-4xl sm:text-6xl">{title}</h1>
      <p className="mt-6 max-w-xl text-lg text-dim">{note}</p>
      <p className="mt-2 text-sm text-dim">Not built yet. Planned for {milestone}.</p>
      <ButtonLink to="/" variant="ghost" className="mt-8">Back to home</ButtonLink>
    </section>
  );
}
