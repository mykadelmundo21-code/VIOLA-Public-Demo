export type NavigationIconName =
  | "dashboard"
  | "students"
  | "violations"
  | "history"
  | "report"
  | "assessments"
  | "interventions"
  | "archive"
  | "reports"
  | "accounts"
  | "monitor"
  | "settings"
  | "logout"
  | "menu";

type NavigationIconProps = {
  name: NavigationIconName;
  className?: string;
};

export default function NavigationIcon({
  name,
  className = "h-5 w-5",
}: NavigationIconProps) {
  const shared = {
    className,
    viewBox: "0 0 24 24",
    fill: "none",
    stroke: "currentColor",
    strokeWidth: 1.8,
    strokeLinecap: "round" as const,
    strokeLinejoin: "round" as const,
    "aria-hidden": true as const,
  };

  switch (name) {
    case "dashboard":
      return (
        <svg {...shared}>
          <rect x="3" y="3" width="8" height="8" rx="2" />
          <rect x="13" y="3" width="8" height="5" rx="2" />
          <rect x="13" y="10" width="8" height="11" rx="2" />
          <rect x="3" y="13" width="8" height="8" rx="2" />
        </svg>
      );
    case "students":
      return (
        <svg {...shared}>
          <circle cx="9" cy="8" r="3.5" />
          <path d="M2.5 20a6.5 6.5 0 0 1 13 0" />
          <path d="M16 5a3.5 3.5 0 0 1 0 6.8M17 14a6.5 6.5 0 0 1 4.5 6" />
        </svg>
      );
    case "violations":
      return (
        <svg {...shared}>
          <path d="m10.3 3.8-8 14A2.1 2.1 0 0 0 4.1 21h15.8a2.1 2.1 0 0 0 1.8-3.2l-8-14a2 2 0 0 0-3.4 0Z" />
          <path d="M12 9v4.5M12 17h.01" />
        </svg>
      );
    case "history":
      return (
        <svg {...shared}>
          <circle cx="12" cy="12" r="9" />
          <path d="M12 7v5l3 2M4.5 7.5 3 4M3 4h4" />
        </svg>
      );
    case "report":
      return (
        <svg {...shared}>
          <path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9Z" />
          <path d="M13 3v7h7M12 13v6M9 16h6" />
        </svg>
      );
    case "assessments":
      return (
        <svg {...shared}>
          <rect x="5" y="4" width="14" height="17" rx="2" />
          <path d="M9 4.5V3h6v1.5M8.5 13l2.2 2.2 4.8-5" />
        </svg>
      );
    case "interventions":
      return (
        <svg {...shared}>
          <path d="M20.8 8.7c0 5.1-8.8 10.3-8.8 10.3S3.2 13.8 3.2 8.7A4.7 4.7 0 0 1 12 6.2a4.7 4.7 0 0 1 8.8 2.5Z" />
          <path d="M12 9v5M9.5 11.5h5" />
        </svg>
      );
    case "archive":
      return (
        <svg {...shared}>
          <path d="M3 7h18v13H3zM2 4h20v3H2zM10 11h4" />
        </svg>
      );
    case "reports":
      return (
        <svg {...shared}>
          <path d="M3 3v18h18" />
          <path d="m7 14 4-4 3 3 6-7" />
          <path d="M16 6h4v4" />
        </svg>
      );
    case "accounts":
      return (
        <svg {...shared}>
          <circle cx="9" cy="8" r="3.5" />
          <path d="M2.5 20a6.5 6.5 0 0 1 13 0M18 8v6M15 11h6M17 18h4M19 16v4" />
        </svg>
      );
    case "monitor":
      return (
        <svg {...shared}>
          <rect x="3" y="4" width="18" height="13" rx="2" />
          <path d="M8 21h8M12 17v4M7 8h4M7 11h6M17 11l1.5 1.5L21 9" />
        </svg>
      );
    case "settings":
      return (
        <svg {...shared}>
          <path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z" />
          <path d="m19.4 15 .1.1 1.1.9-1.5 2.6-1.4-.6a8 8 0 0 1-1.5.9L16 20.5h-3l-.3-1.6a8 8 0 0 1-1.5-.9l-1.4.6-1.5-2.6 1.1-.9a7 7 0 0 1 0-1.8l-1.1-.9 1.5-2.6 1.4.6a8 8 0 0 1 1.5-.9l.3-1.6h3l.3 1.6a8 8 0 0 1 1.5.9l1.4-.6 1.5 2.6-1.1.9a7 7 0 0 1 0 1.7Z" />
        </svg>
      );
    case "logout":
      return (
        <svg {...shared}>
          <path d="M10 17l5-5-5-5M15 12H3" />
          <path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" />
        </svg>
      );
    case "menu":
      return (
        <svg {...shared}>
          <path d="M4 6h16M4 12h16M4 18h16" />
        </svg>
      );
  }
}
