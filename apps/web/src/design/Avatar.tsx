export function Avatar({ name, src, size = 40 }: { name: string; src?: string | null; size?: number }) {
  const initials = name.trim().slice(0, 2).toUpperCase() || "?";
  return (
    <span
      className="pop inline-flex shrink-0 items-center justify-center overflow-hidden border-2 bg-wash font-display shadow-none"
      style={{ width: size, height: size, fontSize: size * 0.45 }}
    >
      {src ? <img src={src} alt="" width={size} height={size} className="h-full w-full object-cover" referrerPolicy="no-referrer" /> : initials}
    </span>
  );
}
