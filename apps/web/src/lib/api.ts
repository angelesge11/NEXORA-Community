// The browser only ever calls same-origin relative URLs. In development Vite proxies /api, /auth and /sanctum to
// Laravel; in production Vercel rewrites do the same. No backend address is ever embedded in the frontend.

export class ApiError extends Error {
  constructor(public status: number, message: string, public errors: Record<string, string[]> = {}) {
    super(message);
  }
}

function xsrfToken(): string | null {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : null;
}

async function ensureCsrf() {
  if (xsrfToken()) return;
  await fetch("/sanctum/csrf-cookie", { headers: { Accept: "application/json" } });
}

export async function api<T>(path: string, init: { method?: string; body?: unknown } = {}): Promise<T> {
  const method = init.method ?? "GET";
  const headers: Record<string, string> = { Accept: "application/json" };
  if (method !== "GET") {
    await ensureCsrf();
    const t = xsrfToken();
    if (t) headers["X-XSRF-TOKEN"] = t;
    if (init.body !== undefined) headers["Content-Type"] = "application/json";
  }

  let res: Response;
  try {
    res = await fetch(path, {
      method, headers,
      body: init.body !== undefined ? JSON.stringify(init.body) : undefined,
    });
  } catch {
    throw new ApiError(0, "Can't reach the NEXORA API. Check your connection and try again.");
  }

  if (res.status === 204) return undefined as T;
  const json = await res.json().catch(() => null);
  if (!res.ok) throw new ApiError(res.status, json?.message ?? "Something went wrong.", json?.errors ?? {});
  return json as T;
}
