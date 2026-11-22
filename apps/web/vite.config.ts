import { defineConfig } from "vitest/config";
import react from "@vitejs/plugin-react";

// Same-origin in development too: the browser talks to :5173 and Vite forwards API paths to Laravel,
// exactly like the Vercel rewrites do in production (so cookies behave identically).
declare const process: { env: Record<string, string | undefined> };
const api = process.env.API_ORIGIN ?? "http://127.0.0.1:8000";

export default defineConfig({
  plugins: [react()],
  server: { port: 5173, proxy: { "/api": api, "/auth": api, "/sanctum": api } },
  test: {
    environment: "jsdom",
    globals: true,
    setupFiles: "./src/test/setup.ts",
  },
});
