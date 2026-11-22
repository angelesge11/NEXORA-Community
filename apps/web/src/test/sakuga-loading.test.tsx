import { render, screen } from "@testing-library/react";
import { createMemoryRouter, RouterProvider } from "react-router-dom";
import { afterEach, describe, expect, it, vi } from "vitest";
import PublicLayout from "../layouts/PublicLayout";
import OverlayLayout from "../layouts/OverlayLayout";
import Overlay from "../overlays/Overlay";
import { AuthProvider } from "../features/auth/AuthProvider";
import { SakugaButton } from "../features/sakuga/SakugaButton";
import { mockApi } from "./helpers";

const scripts = () => Array.from(document.querySelectorAll("script[data-sakuga]")).map((s) => (s as HTMLScriptElement).dataset.sakuga);

function mount(path: string) {
  mockApi({ "GET /api/me": { status: 401, json: {} } });
  const router = createMemoryRouter(
    [
      { element: <PublicLayout />, children: [{ path: "/", element: <p>home</p> }] },
      { element: <OverlayLayout />, children: [{ path: "/overlay/:game", element: <Overlay /> }] },
    ],
    { initialEntries: [path] },
  );
  render(<AuthProvider><RouterProvider router={router} /></AuthProvider>);
}

afterEach(() => { document.querySelectorAll("script[data-sakuga]").forEach((s) => s.remove()); });

describe("where the effects load", () => {
  it("loads button, toast and tooltip on public pages", async () => {
    mount("/");
    expect(await screen.findByText("home")).toBeInTheDocument();
    expect(scripts().sort()).toEqual(["sakuga-button", "sakuga-toast", "sakuga-tooltip"]);
  });

  it("never loads them on OBS overlay routes", async () => {
    mount("/overlay/valorant");
    await new Promise((r) => setTimeout(r, 30));
    expect(scripts()).toEqual([]);
  });

  it("never loads them when the user prefers reduced motion", async () => {
    vi.stubGlobal("matchMedia", (q: string) => ({ matches: q.includes("reduce"), media: q, addEventListener() {}, removeEventListener() {} }));
    mount("/");
    expect(await screen.findByText("home")).toBeInTheDocument();
    expect(scripts()).toEqual([]);
  });
});

describe("controls without the effects provider (admin screens, overlays, fallback)", () => {
  it("render a plain native button that still works", async () => {
    const onClick = vi.fn();
    render(<SakugaButton onClick={onClick}>Save</SakugaButton>);
    const b = screen.getByRole("button", { name: "Save" });
    b.click();
    expect(onClick).toHaveBeenCalledOnce();
    expect(document.querySelector("sakuga-button")).toBeNull();
  });
});
