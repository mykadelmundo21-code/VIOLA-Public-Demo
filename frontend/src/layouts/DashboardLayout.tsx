import { useCallback, useEffect, useState } from "react";
import { Outlet } from "react-router-dom";
import Sidebar from "../components/Sidebar";
import Topbar from "../components/Topbar";
import ToastNotifications from "../components/ToastNotifications";
import { notifyDashboardToast } from "../lib/dashboardNotifications";

export default function DashboardLayout() {
  const [mobileSidebarOpen, setMobileSidebarOpen] =
    useState(false);

  useEffect(() => {
    const originalFetch = window.fetch;
    const wrappedFetch: typeof window.fetch = async (input, init) => {
      const method = (
        init?.method ??
        (input instanceof Request ? input.method : "GET")
      ).toUpperCase();
      const requestUrl = input instanceof Request ? input.url : String(input);
      const requestPath = new URL(requestUrl, window.location.href).pathname;
      const response = await originalFetch(input, init);

      if (response.ok && !requestPath.endsWith("/ai/enhance-draft")) {
        const messages: Record<string, string> = {
          POST: "Submitted successfully.",
          PUT: "Changes saved successfully.",
          PATCH: "Changes saved successfully.",
          DELETE: "Deleted successfully.",
        };
        const message = messages[method];

        if (message) {
          notifyDashboardToast(message);
        }
      }

      return response;
    };

    window.fetch = wrappedFetch;

    return () => {
      if (window.fetch === wrappedFetch) {
        window.fetch = originalFetch;
      }
    };
  }, []);

  const openMobileSidebar = useCallback(() => {
    setMobileSidebarOpen(true);
  }, []);

  const closeMobileSidebar = useCallback(() => {
    setMobileSidebarOpen(false);
  }, []);

  return (
    <div className="viola-app min-h-screen overflow-x-clip bg-[#f6f5fc] dark:bg-gray-950">
      <ToastNotifications />

      {/* Sidebar */}
      <Sidebar
        mobileOpen={mobileSidebarOpen}
        onOpen={openMobileSidebar}
        onClose={closeMobileSidebar}
      />

      {/* Main Application */}
      <div className="min-h-screen lg:pl-64">
        {/* Topbar */}
        <Topbar />

        {/* Page Content */}
        <main className="mx-auto w-full min-w-0 max-w-[1600px] px-4 pb-28 pt-5 sm:px-6 md:px-8 md:py-8 lg:pb-10">
          <Outlet />
        </main>
      </div>
    </div>
  );
}