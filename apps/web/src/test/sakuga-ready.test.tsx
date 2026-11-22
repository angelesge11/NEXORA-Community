import { render, screen, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { SakugaProvider } from "../features/sakuga/SakugaProvider";
import { SakugaButton } from "../features/sakuga/SakugaButton";
import { SakugaTooltip } from "../features/sakuga/SakugaTooltip";

// Stand-ins for the real custom elements (the vendored scripts need a canvas browser).
const doneSpy = vi.fn();
class FakeButton extends HTMLElement { done = doneSpy; }
class FakeToast extends HTMLElement { show = vi.fn(); }
customElements.define("sakuga-button", FakeButton);
customElements.define("sakuga-toast", FakeToast);
customElements.define("sakuga-tooltip", class extends HTMLElement {});

const setup = (props: Partial<Parameters<typeof SakugaButton>[0]> = {}) =>
  render(<SakugaProvider><SakugaButton {...props}>Go</SakugaButton><SakugaTooltip text="hint" label="Help" /></SakugaProvider>);

describe("with effects loaded", () => {
  it("uses the custom elements and never sets disabled unless disabled", async () => {
    setup({ variant: "secondary", type: "submit" });
    await waitFor(() => expect(document.querySelector("sakuga-button")).not.toBeNull());
    const el = document.querySelector<HTMLElement>("sakuga-button")!;
    expect(el.hasAttribute("disabled")).toBe(false); // React 18 would stringify `false` and disable it
    expect(el.getAttribute("variant")).toBe("secondary");
    expect(el.getAttribute("type")).toBe("submit");
    expect(document.querySelector("sakuga-toast")).not.toBeNull();
    expect(document.querySelector("sakuga-tooltip")).toHaveAttribute("text", "hint");
  });

  it("sets disabled when disabled and ignores clicks", async () => {
    const onClick = vi.fn();
    setup({ disabled: true, onClick });
    await waitFor(() => expect(document.querySelector("sakuga-button")).not.toBeNull());
    const el = document.querySelector<HTMLElement>("sakuga-button")!;
    expect(el.hasAttribute("disabled")).toBe(true);
    el.click();
    expect(onClick).not.toHaveBeenCalled();
  });

  it("forwards clicks and exposes done()", async () => {
    const onClick = vi.fn();
    const ref = { current: null as null | { done: () => void } };
    render(<SakugaProvider><SakugaButton ref={ref} onClick={onClick}>Go</SakugaButton></SakugaProvider>);
    await waitFor(() => expect(document.querySelector("sakuga-button")).not.toBeNull());
    document.querySelector<HTMLElement>("sakuga-button")!.click();
    expect(onClick).toHaveBeenCalledOnce();
    ref.current!.done();
    expect(doneSpy).toHaveBeenCalledOnce();
    expect(screen.queryByRole("button")).toBeNull(); // no native fallback rendered alongside
  });
});
