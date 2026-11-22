export function Logo({ className = "h-7" }: { className?: string }) {
  return (
    <span className="inline-flex items-center gap-2.5" aria-label="NEXORA">
      <svg viewBox="0 0 32 32" className={className} aria-hidden="true">
        <path d="M5 27V5h5.5L22 20.5V5h5v22h-5.5L10 11.5V27z" fill="#1D1A4A" />
        <path d="M22 5h5v5z" fill="#FF5FA8" />
      </svg>
      <span className="font-display text-xl tracking-[0.08em]">NEXORA</span>
    </span>
  );
}
