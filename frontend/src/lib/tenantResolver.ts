import { DEFAULT_BRANDING, type TenantBranding } from "../config/tenants";

/**
 * Extracts the tenant slug from the window location hostname.
 * Examples:
 * - demo.viola.com -> demo
 * - demo.localhost:5173 -> demo
 * - localhost / 127.0.0.1 -> default
 */
export function getTenantSlugFromHostname(
  hostname: string = window.location.hostname
): string {
  const cleanHost = hostname.split(":")[0].toLowerCase();

  if (
    cleanHost === "localhost" ||
    cleanHost === "127.0.0.1" ||
    /^\d+\.\d+\.\d+\.\d+$/.test(cleanHost)
  ) {
    return "default";
  }

  if (cleanHost.endsWith(".localhost")) {
    return cleanHost.replace(".localhost", "");
  }

  const parts = cleanHost.split(".");
  if (parts.length >= 3) {
    return parts[0];
  }

  return "default";
}

export function getCurrentTenantBranding(): TenantBranding {
  const slug = getTenantSlugFromHostname();
  return { ...DEFAULT_BRANDING, id: slug };
}
