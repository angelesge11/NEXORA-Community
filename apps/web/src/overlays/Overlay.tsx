import { useParams } from "react-router-dom";

/**
 * Overlay route stub. Real data wiring (read-only public endpoint + Reverb)
 * arrives in Milestone 07. Renders nothing visible so it never fakes live data.
 */
export default function Overlay() {
  const { game } = useParams();
  return <div data-overlay={game} aria-hidden="true" />;
}
