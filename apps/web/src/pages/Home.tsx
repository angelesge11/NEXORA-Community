import { motion, MotionConfig } from "framer-motion";
import { ArrowUpRight, Trophy } from "lucide-react";
import { Link } from "react-router-dom";
import { Panel, AnchorButton, ButtonLink, SampleMark, SectionHeader, cx, gameBg, gameText } from "../design/primitives";
import { games, players, results, teams, tftStandings } from "../data/sample";
import { GAME_META } from "../lib/constants";
import { formatWhen } from "../lib/time";
import type { EventItem, Paginated } from "../lib/types";
import { useApiData } from "../lib/useApiData";
import { EventList, listLabel } from "../features/events/EventList";

const shell = "mx-auto max-w-shell px-5 lg:px-10";

const loop = ["Discover", "Connect", "Register", "Compete", "Track", "Progress", "Celebrate"];

export default function Home() {
  const upcoming = useApiData<Paginated<EventItem>>("/api/events?when=upcoming&page=1");
  const events = upcoming.data?.data;
  const failed = upcoming.status === "error" && !upcoming.data;

  return (
    <MotionConfig reducedMotion="user">
      <Hero next={events?.[0]} loading={upcoming.initialLoading} />
      <GamesIndex />
      <Schedule events={events} loading={upcoming.initialLoading} failed={failed} />
      <Scoreboards />
      <Community />
      <Loop />
    </MotionConfig>
  );
}

/* The one orchestrated moment: tagline lines slide into an offset stack, then the lobby board cuts in. */
function Hero({ next, loading }: { next?: EventItem; loading: boolean }) {
  return (
    <section className={cx(shell, "grid gap-10 pb-10 pt-14 lg:grid-cols-[1.35fr_1fr] lg:items-end lg:pt-24")}>
      <div>
        <h1 className="sticker text-[clamp(2.6rem,7vw,6rem)] leading-[1.02]">
          <motion.span className="block" initial={{ x: -60, opacity: 0 }} animate={{ x: 0, opacity: 1 }} transition={{ duration: 0.6, ease: [0.2, 0.7, 0.2, 1] }}>
            Play
          </motion.span>
          <motion.span className="block" initial={{ x: -60, opacity: 0 }} animate={{ x: 0, opacity: 1 }} transition={{ duration: 0.6, delay: 0.08, ease: [0.2, 0.7, 0.2, 1] }}>
            Together.
          </motion.span>
          <motion.span className="outline-text mt-2 block pl-[8vw] lg:pl-24" initial={{ x: 60, opacity: 0 }} animate={{ x: 0, opacity: 1 }} transition={{ duration: 0.6, delay: 0.2, ease: [0.2, 0.7, 0.2, 1] }}>
            Rise
          </motion.span>
          <motion.span className="block pl-[8vw] text-pink lg:pl-24" initial={{ x: 60, opacity: 0 }} animate={{ x: 0, opacity: 1 }} transition={{ duration: 0.6, delay: 0.28, ease: [0.2, 0.7, 0.2, 1] }}>
            Together.
          </motion.span>
        </h1>
        <p className="mt-8 max-w-md text-lg text-dim">
          NEXORA is where players, teams, and communities find tournaments, sign up, compete, and build a record that follows them from season to season.
        </p>
        <div className="mt-8 flex flex-wrap gap-3">
          <ButtonLink to="/events">Browse events</ButtonLink>
          <AnchorButton href="#loop">How NEXORA works</AnchorButton>
        </div>
      </div>

      <motion.div initial={{ opacity: 0, y: 24 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.6, delay: 0.5 }}>
        <Panel className="lg:translate-y-4">
          <div className="p-6">
            <h2 className="text-xl">Next lobby</h2>
            {next ? (
              <>
                <div className="mt-5 flex gap-4">
                  <span className={cx("w-1 shrink-0", gameBg(GAME_META[next.game]?.accent ?? ""))} aria-hidden="true" />
                  <div>
                    <Link to={`/events/${next.slug}`} className="font-display text-3xl leading-none hover:text-pinkdeep">{next.title}</Link>
                    <p className="mt-2 text-sm text-dim">{next.game_label} · {next.mode_label}</p>
                  </div>
                </div>
                <dl className="mt-6 grid grid-cols-3 border-t border-line pt-4 text-sm">
                  <div><dt className="text-dim">Starts</dt><dd className="score mt-1 text-base">{formatWhen(next.starts_at)}</dd></div>
                  <div><dt className="text-dim">Slots</dt><dd className="score mt-1 text-base">{next.registered_count}/{next.capacity}</dd></div>
                  <div><dt className="text-dim">Status</dt><dd className="mt-1 font-semibold text-gold">{listLabel(next).text}</dd></div>
                </dl>
              </>
            ) : (
              <p className="mt-5 text-dim">{loading ? "Loading…" : "No event is scheduled yet."}</p>
            )}
            <Link to="/events" className="mt-6 inline-flex items-center gap-1.5 font-semibold text-ink hover:text-pinkdeep">
              See all events <ArrowUpRight size={16} />
            </Link>
          </div>
        </Panel>
      </motion.div>
    </section>
  );
}

/* Ruled index, not a card grid. The accent bar is the game's colour. */
function GamesIndex() {
  return (
    <section className={cx(shell, "pt-20")} aria-labelledby="games-h">
      <SectionHeader id="games-h" title="Six ways to compete" aside={<p className="max-w-sm text-sm text-dim">Each game keeps its own rules and scoring. TFT lobbies are not forced into brackets.</p>} />
      <ul>
        {games.map((g) => (
          <li key={g.id} className="group grid grid-cols-[6px_1fr] gap-5 border-b border-line py-5 transition-colors hover:bg-wash md:grid-cols-[6px_1.2fr_1fr_1.4fr] md:items-center md:gap-8 md:px-2">
            <span className={cx("self-stretch", gameBg(g.accent))} aria-hidden="true" />
            <h3 className="text-2xl sm:text-3xl">{g.name}</h3>
            <p className={cx("col-start-2 font-semibold md:col-start-auto", gameText(g.accent))}>{g.modes.join(" · ")}</p>
            <p className="col-start-2 text-dim md:col-start-auto">{g.format}</p>
          </li>
        ))}
      </ul>
    </section>
  );
}

function Schedule({ events, loading, failed }: { events?: EventItem[]; loading: boolean; failed: boolean }) {
  return (
    <section className={cx(shell, "pt-24")} aria-labelledby="events-h">
      <SectionHeader id="events-h" title="Coming up" />
      <div className="grid gap-px bg-ink lg:grid-cols-[1fr_1.6fr]">
        <div className="bg-paper pb-6 lg:pr-10 lg:pb-0">
          <p className="max-w-xs text-lg text-dim">
            Sign in with Discord, pick an event, and register on the site. Organizers approve entries and run check-in, so the lobby is set before start time.
          </p>
          <ButtonLink to="/events" className="mt-6">View event calendar</ButtonLink>
        </div>
        <div className="bg-paper lg:pl-10">
          {loading && <p className="py-4 text-dim">Loading events…</p>}
          {failed && <p className="py-4 text-dim">Events couldn't be loaded right now.</p>}
          {events && events.length === 0 && <p className="py-4 text-dim">No events are scheduled yet. Check back soon.</p>}
          {events && events.length > 0 && <EventList events={events.slice(0, 5)} />}
        </div>
      </div>
    </section>
  );
}

function Scoreboards() {
  return (
    <section className={cx(shell, "pt-24")} aria-labelledby="results-h">
      <SectionHeader id="results-h" title="On the board" aside={<SampleMark />} />
      <div className="grid gap-8 lg:grid-cols-[1.5fr_1fr]">
        <div>
          <h3 className="mb-3 text-xl font-bold text-dim">Recent results</h3>
          <ul className="border-t border-line">
            {results.map((r) => {
              const aWon = r.scoreA > r.scoreB;
              return (
                <li key={r.id} className="grid grid-cols-[4px_1fr_auto] gap-4 border-b border-line py-4">
                  <span className={gameBg(r.accent)} aria-hidden="true" />
                  <div>
                    <p className="text-sm text-dim">{r.tournament} · {r.format}</p>
                    <p className="mt-1 grid grid-cols-[1fr_auto] items-baseline gap-x-6 font-display text-xl">
                      <span className={aWon ? "" : "text-dim"}>{r.a}</span>
                      <span className={cx("score text-xl", aWon && "text-gold")}>{r.scoreA}</span>
                      <span className={aWon ? "text-dim" : ""}>{r.b}</span>
                      <span className={cx("score text-xl", !aWon && "text-gold")}>{r.scoreB}</span>
                    </p>
                  </div>
                  <span className={cx("self-start text-sm font-bold", gameText(r.accent))}>{r.game}</span>
                </li>
              );
            })}
          </ul>
        </div>

        <Panel>
          <div className="p-6">
            <h3 className="flex items-center gap-2 text-xl"><Trophy size={20} className="text-gold" /> TFT Solo standings</h3>
            <p className="mt-1 text-sm text-dim">Cumulative points after four games</p>
            <table className="mt-4 w-full text-left">
              <caption className="sr-only">TFT Solo cumulative standings</caption>
              <thead className="sr-only"><tr><th>Rank</th><th>Player</th><th>Recent placements</th><th>Points</th></tr></thead>
              <tbody>
                {tftStandings.map((s) => (
                  <tr key={s.rank} className="border-t border-line">
                    <td className={cx("score w-8 py-2.5 text-lg", s.rank === 1 ? "text-gold" : "text-dim")}>{s.rank}</td>
                    <td className="font-display text-lg">{s.name}</td>
                    <td className="score hidden text-xs text-dim sm:table-cell">{s.last.join(" ")}</td>
                    <td className={cx("score text-right text-lg", s.rank === 1 && "text-gold")}>{s.points}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Panel>
      </div>
    </section>
  );
}

function Community() {
  return (
    <section className={cx(shell, "pt-24")} aria-labelledby="community-h">
      <SectionHeader id="community-h" title="Faces and flags" aside={<SampleMark />} />
      <div className="grid gap-12 lg:grid-cols-2">
        <div>
          <h3 className="mb-3 text-xl font-bold text-dim">Featured players</h3>
          <ul className="border-t border-line">
            {players.map((p) => (
              <li key={p.handle} className="flex items-baseline justify-between gap-4 border-b border-line py-3">
                <span className="font-display text-2xl">{p.handle}</span>
                <span className="text-sm text-dim">{p.games.join(", ")}</span>
                <span className="score text-sm">{p.titles > 0 && <Trophy size={14} className="mr-1 inline text-gold" />}{p.titles} titles · {p.entered} events</span>
              </li>
            ))}
          </ul>
        </div>
        <div>
          <h3 className="mb-3 text-xl font-bold text-dim">Featured teams</h3>
          <ul className="border-t border-line">
            {teams.map((t) => (
              <li key={t.name} className="flex items-baseline justify-between gap-4 border-b border-line py-3">
                <span className="font-display text-2xl">{t.name}</span>
                <span className="text-sm text-dim">{t.game}</span>
                <span className="score text-sm">{t.record}</span>
              </li>
            ))}
          </ul>
        </div>
      </div>
    </section>
  );
}

/* A genuine sequence, so the numbering means something. */
function Loop() {
  return (
    <section id="loop" className={cx(shell, "scroll-mt-24 pt-24")} aria-labelledby="loop-h">
      <h2 id="loop-h" className="max-w-3xl text-3xl leading-[1.1] sm:text-5xl">
        From first look to the trophy shelf, in one place.
      </h2>
      <ol className="mt-10 grid border-t border-line sm:grid-cols-2 lg:grid-cols-7">
        {loop.map((step, i) => (
          <li key={step} className="border-b border-line py-5 pr-4 lg:border-b-0 lg:border-r lg:pl-4 lg:first:pl-0 lg:last:border-r-0">
            <span className="score text-sm text-pinkdeep">{i + 1}</span>
            <p className="font-display text-2xl lg:text-xl xl:text-2xl">{step}</p>
          </li>
        ))}
      </ol>
    </section>
  );
}
