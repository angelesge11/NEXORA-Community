/** @type {import('tailwindcss').Config} */
export default {
  content: ["./index.html", "./src/**/*.{ts,tsx}"],
  theme: {
    extend: {
      colors: {
        // Anime-pastel palette, derived from Sakuga VFX defaults (--sk-*), text tones darkened for contrast.
        paper: "#FBFAFF",
        card: "#FFFFFF",
        wash: "#EFEEFF",
        line: "#C9CBE0",
        ink: "#1D1A4A",
        dim: "#6A649A",
        pri: "#8F8DF7",
        soft: "#B8B3FF",
        pink: "#FF5FA8",
        pinkdeep: "#D4287A",
        gold: "#8F5A00",
        game: { lol: "#1F6F94", tft: "#1B7A5E", val: "#C42F36", cs2: "#8F5A0C", r6: "#566B7D" },
      },
      fontFamily: {
        display: ['"Dela Gothic One"', "Impact", "sans-serif"],
        body: ['"Zen Maru Gothic"', "system-ui", "sans-serif"],
        mono: ['"JetBrains Mono"', "ui-monospace", "monospace"],
      },
      maxWidth: { shell: "88rem" },
    },
  },
  plugins: [],
};
