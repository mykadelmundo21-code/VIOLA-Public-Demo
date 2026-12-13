import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { DASHBOARD_TOAST_EVENT } from "../lib/dashboardNotifications";

type DashboardNotification = {
  id: number;
  message: string;
};

export default function ToastNotifications() {
  const [notifications, setNotifications] = useState<
    DashboardNotification[]
  >([]);

  useEffect(() => {
    let nextId = 0;
    const handleNotification = (event: Event) => {
      const { message } = (event as CustomEvent<{ message: string }>).detail;

      if (!message) {
        return;
      }

      setNotifications((current) => [
        ...current,
        { id: ++nextId, message },
      ]);
    };

    window.addEventListener(DASHBOARD_TOAST_EVENT, handleNotification);

    return () => {
      window.removeEventListener(DASHBOARD_TOAST_EVENT, handleNotification);
    };
  }, []);

  const notification = notifications[0];

  useEffect(() => {
    if (!notification) {
      return;
    }

    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setNotifications((current) => current.slice(1));
      }
    };

    window.addEventListener("keydown", handleEscape);
    return () => window.removeEventListener("keydown", handleEscape);
  }, [notification]);

  if (!notification) {
    return null;
  }

  return createPortal(
    <div className="fixed inset-0 z-[99999] flex items-center justify-center bg-gray-950/50 p-4 backdrop-blur-sm">
      <section
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="dashboard-success-title"
        aria-describedby="dashboard-success-message"
        className="max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 text-center shadow-2xl dark:bg-gray-900 sm:p-8"
      >
        <div
          aria-hidden="true"
          className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-3xl font-bold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
        >
          ✓
        </div>
        <h2
          id="dashboard-success-title"
          className="mt-4 text-xl font-bold text-gray-900 dark:text-white"
        >
          Success
        </h2>
        <p
          id="dashboard-success-message"
          className="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300"
        >
          {notification.message}
        </p>
        {notifications.length > 1 && (
          <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">
            {notifications.length - 1} more successful action
            {notifications.length === 2 ? "" : "s"} to review
          </p>
        )}
        <button
          type="button"
          autoFocus
          onClick={() => setNotifications((current) => current.slice(1))}
          className="mt-6 min-h-11 w-full rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900"
        >
          OK
        </button>
      </section>
    </div>,
    document.body,
  );
}
