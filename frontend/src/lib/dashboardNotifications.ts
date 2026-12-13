export const DASHBOARD_TOAST_EVENT = "viola-dashboard-toast";

export function notifyDashboardToast(message: string) {
  window.dispatchEvent(
    new CustomEvent(DASHBOARD_TOAST_EVENT, {
      detail: { message },
    }),
  );
}
