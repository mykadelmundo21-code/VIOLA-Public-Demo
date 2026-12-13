import { useEffect, useMemo, useState } from "react";
import {
  NavLink,
  useLocation,
  useNavigate,
} from "react-router-dom";
import BrandIdentity from "./BrandIdentity";
import NavigationIcon, { type NavigationIconName } from "./NavigationIcon";

type MenuItem = {
  label: string;
  icon: NavigationIconName;
  path: string;
};

type User = {
  id: number;
  name: string;
  email: string;
  role: string;
  [key: string]: any;
};

type SidebarProps = {
  mobileOpen: boolean;
  onOpen: () => void;
  onClose: () => void;
};

import { API_BASE_URL } from "../config/api";

const guidanceMenu: MenuItem[] = [
  {
    label: "Dashboard",
    icon: "dashboard",
    path: "/guidance",
  },
  {
    label: "Students",
    icon: "students",
    path: "/guidance/students",
  },
  {
    label: "Violations",
    icon: "violations",
    path: "/guidance/violations",
  },
  {
    label: "Report Violation",
    icon: "report",
    path: "/guidance/report-violation",
  },
  {
    label: "Assessments",
    icon: "assessments",
    path: "/guidance/assessments",
  },
  {
    label: "Interventions",
    icon: "interventions",
    path: "/guidance/interventions",
  },
  {
    label: "Archive History",
    icon: "archive",
    path: "/guidance/archive",
  },
  {
    label: "Reports",
    icon: "reports",
    path: "/guidance/reports",
  },
  {
    label: "Account Management",
    icon: "accounts",
    path: "/guidance/accounts",
  },
];

const teacherMenu: MenuItem[] = [
  {
    label: "Dashboard",
    icon: "dashboard",
    path: "/teacher",
  },
  {
    label: "Students",
    icon: "students",
    path: "/teacher/students",
  },
  {
    label: "Violations",
    icon: "violations",
    path: "/teacher/violations",
  },
  {
    label: "Violation History",
    icon: "history",
    path: "/teacher/violation-history",
  },
];

const parentMenu: MenuItem[] = [
  {
    label: "Dashboard",
    icon: "dashboard",
    path: "/parent",
  },
  {
    label: "My Student",
    icon: "students",
    path: "/parent/student",
  },
  {
    label: "Violations",
    icon: "violations",
    path: "/parent/violations",
  },
];

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") ||
    sessionStorage.getItem("viola_token")
  );
}

function getStoredUser(): User | null {
  const raw =
    localStorage.getItem("viola_user") ||
    sessionStorage.getItem("viola_user");

  if (!raw) {
    return null;
  }

  try {
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

function clearAuthStorage() {
  localStorage.removeItem("viola_token");
  localStorage.removeItem("viola_user");
  localStorage.removeItem("viola_portal");

  sessionStorage.removeItem("viola_token");
  sessionStorage.removeItem("viola_user");
  sessionStorage.removeItem("viola_portal");
}

function getHomePath(role: string) {
  switch (role.toLowerCase()) {
    case "guidance":
    case "guidance_assistant":
      return "/guidance";

    case "teacher":
      return "/teacher";

    case "parent":
      return "/parent";

    default:
      return "/login";
  }
}

export default function Sidebar({
  mobileOpen,
  onOpen,
  onClose,
}: SidebarProps) {
  const location = useLocation();
  const navigate = useNavigate();

  const [loggingOut, setLoggingOut] =
    useState(false);

  const [user, setUser] =
    useState<User | null>(
      getStoredUser(),
    );

  useEffect(() => {
    const handleAuthChanged = (
      event: Event,
    ) => {
      const customEvent =
        event as CustomEvent<User>;

      if (customEvent.detail) {
        setUser(customEvent.detail);
      } else {
        setUser(getStoredUser());
      }
    };

    const handleStorageChanged = () => {
      setUser(getStoredUser());
    };

    window.addEventListener(
      "viola-auth-changed",
      handleAuthChanged,
    );

    window.addEventListener(
      "storage",
      handleStorageChanged,
    );

    return () => {
      window.removeEventListener(
        "viola-auth-changed",
        handleAuthChanged,
      );

      window.removeEventListener(
        "storage",
        handleStorageChanged,
      );
    };
  }, []);

  const currentPortal =
    user?.role?.toLowerCase() || "";

  const menuItems = useMemo(() => {
    if (currentPortal === "guidance") {
      return guidanceMenu;
    }

    if (currentPortal === "guidance_assistant") {
      return guidanceMenu.filter(
        (item) =>
          item.path !== "/guidance/archive" &&
          item.path !== "/guidance/reports" &&
          item.path !== "/guidance/accounts",
      );
    }

    if (currentPortal === "teacher") {
      return teacherMenu;
    }

    if (currentPortal === "parent") {
      return parentMenu;
    }

    return [];
  }, [currentPortal]);

  const mobileMenuItems = menuItems.filter((item) =>
    [
      "/guidance",
      "/guidance/students",
      "/guidance/violations",
      "/guidance/report-violation",
      "/teacher",
      "/teacher/students",
      "/teacher/violations",
      "/teacher/violation-history",
      "/parent",
      "/parent/student",
      "/parent/violations",
    ].includes(item.path),
  );

  useEffect(() => {
    const expectedPrefix =
      currentPortal === "guidance" || currentPortal === "guidance_assistant"
        ? "/guidance"
        : currentPortal === "teacher"
          ? "/teacher"
          : currentPortal === "parent"
            ? "/parent"
            : "";

    if (
      expectedPrefix &&
      !location.pathname.startsWith(
        expectedPrefix,
      ) &&
      !location.pathname.startsWith(
        "/settings",
      )
    ) {
      navigate(
        getHomePath(currentPortal),
        {
          replace: true,
        },
      );
    }
  }, [
    currentPortal,
    location.pathname,
    navigate,
  ]);

  useEffect(() => {
    onClose();
  }, [
    location.pathname,
    onClose,
  ]);

  useEffect(() => {
    if (mobileOpen) {
      document.body.style.overflow =
        "hidden";
    } else {
      document.body.style.overflow =
        "";
    }

    return () => {
      document.body.style.overflow =
        "";
    };
  }, [mobileOpen]);

  useEffect(() => {
    const handleKeyDown = (
      event: KeyboardEvent,
    ) => {
      if (event.key === "Escape") {
        onClose();
      }
    };

    window.addEventListener(
      "keydown",
      handleKeyDown,
    );

    return () => {
      window.removeEventListener(
        "keydown",
        handleKeyDown,
      );
    };
  }, [onClose]);

  const handleLogout = async () => {
    if (loggingOut) {
      return;
    }

    setLoggingOut(true);

    const token =
      getAuthToken();

    try {
      if (token) {
        await fetch(
          `${API_BASE_URL}/logout`,
          {
            method: "POST",
            headers: {
              Accept:
                "application/json",
              Authorization:
                `Bearer ${token}`,
            },
          },
        );
      }
    } catch {
    } finally {
      clearAuthStorage();

      setUser(null);

      window.dispatchEvent(
        new CustomEvent(
          "viola-auth-changed",
          {
            detail: null,
          },
        ),
      );

      onClose();

      navigate("/login", {
        replace: true,
      });

      setLoggingOut(false);
    }
  };

  const navigationContent = (
    <>
      <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-5">
        <p className="px-3 pb-3 text-[10px] font-semibold uppercase tracking-widest text-gray-500 dark:text-gray-400">
          Main Menu
        </p>

        {menuItems.map((item) => (
          <NavLink
            key={item.label}
            to={item.path}
            end
            className={({ isActive }) =>
              `flex items-center rounded-xl px-3 py-3 text-sm font-medium transition ${
                isActive
                  ? "bg-violet-600 text-white shadow-lg shadow-violet-950/20"
                  : "text-slate-300 hover:bg-white/10 hover:text-white"
              }`
            }
          >
            <span className="flex w-7 justify-center">
              <NavigationIcon name={item.icon} />
            </span>

            <span>{item.label}</span>
          </NavLink>
        ))}
      </nav>

      <div className="border-t border-white/10 p-3">
        <NavLink
          to="/settings"
          end
          className={({ isActive }) =>
            `flex w-full items-center rounded-xl px-3 py-3 text-sm font-medium transition ${
              isActive
                ? "bg-violet-600 text-white"
                : "text-slate-300 hover:bg-white/10 hover:text-white"
            }`
          }
        >
          <span className="mr-3 flex w-7 justify-center">
            <NavigationIcon name="settings" />
          </span>

          Settings
        </NavLink>

        <button
          type="button"
          onClick={handleLogout}
          disabled={loggingOut}
          className="mt-1 flex w-full items-center rounded-xl px-3 py-3 text-sm font-medium text-slate-300 transition hover:bg-white/10 hover:text-white disabled:cursor-not-allowed disabled:opacity-60"
        >
          <span className="mr-3 flex w-7 justify-center">
            <NavigationIcon name="logout" />
          </span>

          {loggingOut
            ? "Logging out..."
            : "Logout"}
        </button>
      </div>
    </>
  );

  return (
    <>
      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 border-r border-white/10 bg-[#171532] text-white shadow-2xl shadow-violet-950/10 lg:flex lg:flex-col">
        <div className="flex min-h-28 shrink-0 items-center border-b border-white/10 px-5 py-4">
          <BrandIdentity className="w-full" />
        </div>

        {navigationContent}
      </aside>

      {mobileOpen && (
        <button
          type="button"
          aria-label="Close navigation"
          onClick={onClose}
          className="fixed inset-0 z-40 bg-slate-950/55 backdrop-blur-sm lg:hidden"
        />
      )}

      <aside
        className={`fixed inset-y-0 right-0 z-50 flex w-72 max-w-[85vw] flex-col border-l border-white/10 bg-[#171532] text-white shadow-2xl transition-transform duration-300 ease-in-out lg:hidden ${
          mobileOpen
            ? "translate-x-0"
            : "translate-x-full"
        }`}
      >
        <div className="flex min-h-28 shrink-0 items-center justify-between border-b border-white/10 px-5 py-4">
          <div className="min-w-0">
            <BrandIdentity />
          </div>

          <button
            type="button"
            onClick={onClose}
            aria-label="Close menu"
            className="flex h-9 w-9 items-center justify-center rounded-xl text-xl text-slate-300 transition hover:bg-white/10 hover:text-white"
          >
            ×
          </button>
        </div>

        {navigationContent}
      </aside>

      <nav
        aria-label="Mobile navigation"
        className="fixed inset-x-0 bottom-0 z-30 border-t border-violet-100 bg-white/95 px-1 pb-[max(env(safe-area-inset-bottom),0.35rem)] pt-2 shadow-[0_-8px_30px_rgba(45,35,100,0.08)] backdrop-blur-xl dark:border-gray-800 dark:bg-gray-900/95 lg:hidden"
      >
        <div className="mx-auto grid max-w-lg grid-flow-col auto-cols-fr items-stretch">
          {mobileMenuItems.map((item) => (
            <NavLink
              key={item.path}
              to={item.path}
              end
              aria-label={item.label}
              className={({ isActive }) =>
                `flex min-w-0 flex-1 flex-col items-center gap-1 rounded-xl px-1 py-1.5 text-[11px] font-semibold transition ${
                  isActive
                    ? "text-violet-700 dark:text-violet-300"
                    : "text-slate-500 dark:text-slate-400"
                }`
              }
            >
              {({ isActive }) => (
                <>
                  <span
                    className={`flex h-10 w-10 items-center justify-center rounded-xl ${
                      isActive
                        ? "bg-violet-100 dark:bg-violet-500/20"
                        : ""
                    }`}
                  >
                    <NavigationIcon name={item.icon} className="h-6 w-6" />
                  </span>
                  <span className="h-4 max-w-full truncate text-[11px] leading-4">
                    {item.label === "Report Violation"
                      ? "Report"
                      : item.label === "My Student"
                        ? "Student"
                        : item.label}
                  </span>
                </>
              )}
            </NavLink>
          ))}
          <button
            type="button"
            onClick={onOpen}
            aria-label="Open navigation menu"
            aria-expanded={mobileOpen}
            className={`flex min-w-0 flex-1 flex-col items-center gap-1 rounded-xl px-1 py-1.5 text-[11px] font-semibold transition ${
              mobileOpen
                ? "text-violet-700 dark:text-violet-300"
                : "text-slate-500 dark:text-slate-400"
            }`}
          >
            <span
              className={`flex h-10 w-10 items-center justify-center rounded-xl ${
                mobileOpen
                  ? "bg-violet-100 dark:bg-violet-500/20"
                  : ""
              }`}
            >
              <NavigationIcon name="menu" className="h-6 w-6" />
            </span>
            <span className="h-4 max-w-full truncate text-[11px] leading-4">
              Menu
            </span>
          </button>
        </div>
      </nav>
    </>
  );
}