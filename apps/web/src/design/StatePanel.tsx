import { Loader2, TriangleAlert } from "lucide-react";
import { SakugaButton } from "../features/sakuga/SakugaButton";

interface Props {
  kind: "loading" | "error" | "empty";
  title: string;
  message?: string;
  onRetry?: () => void;
}

/** Shared loading / error / empty block for data-driven pages. */
export function StatePanel({ kind, title, message, onRetry }: Props) {
  return (
    <section className="mx-auto max-w-shell px-5 py-24 lg:px-10" role={kind === "error" ? "alert" : "status"}>
      <div className="flex items-center gap-3">
        {kind === "loading" && <Loader2 className="animate-spin text-dim" />}
        {kind === "error" && <TriangleAlert className="text-pinkdeep" />}
        <h1 className="text-3xl sm:text-4xl">{title}</h1>
      </div>
      {message && <p className="mt-4 max-w-xl text-dim">{message}</p>}
      {onRetry && <div className="mt-6"><SakugaButton onClick={onRetry}>Try again</SakugaButton></div>}
    </section>
  );
}
