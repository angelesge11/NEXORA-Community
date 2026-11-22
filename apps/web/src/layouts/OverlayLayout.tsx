import { useEffect } from "react";
import { Outlet } from "react-router-dom";

/** Transparent, chrome-free shell for OBS Browser Sources. */
export default function OverlayLayout() {
  useEffect(() => {
    const { body, documentElement: html } = document;
    const prev = { b: body.style.background, bi: body.style.backgroundImage, h: html.style.background };
    body.style.background = "transparent";
    body.style.backgroundImage = "none";
    html.style.background = "transparent";
    return () => {
      body.style.background = prev.b;
      body.style.backgroundImage = prev.bi;
      html.style.background = prev.h;
    };
  }, []);
  return <Outlet />;
}
