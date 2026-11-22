import type { DetailedHTMLProps, HTMLAttributes } from "react";

type El<T = object> = DetailedHTMLProps<HTMLAttributes<HTMLElement>, HTMLElement> & T;

declare module "react" {
  namespace JSX {
    interface IntrinsicElements {
      "sakuga-button": El<{ variant?: "secondary"; type?: "submit"; disabled?: "" }>;
      "sakuga-toast": El<{ duration?: string; message?: string }>;
      "sakuga-tooltip": El<{ text?: string; label?: string }>;
    }
  }
}
