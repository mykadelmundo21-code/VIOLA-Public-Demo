/**
 * Centralized API and Backend Configuration
 *
 * Managed via environment variables:
 * - VITE_API_URL: Full base URL to the API (e.g., "https://your-viola-domain.com/api")
 */

export const API_BASE_URL: string = (
  import.meta.env.VITE_API_URL ||
  (import.meta.env.PROD
    ? "/api"
    : "http://127.0.0.1:8000/api")
).replace(/\/+$/, "");

// Alias for pages/components that use API_URL
export const API_URL = API_BASE_URL;

/**
 * Base URL for static/media assets (strips /api from the end).
 * e.g., "http://127.0.0.1:8000"
 */
export const BACKEND_URL: string = API_BASE_URL.replace(/\/api\/?$/, "");

/**
 * Helper to build API endpoints safely.
 * @example apiUrl("/teacher/dashboard") -> "http://127.0.0.1:8000/api/teacher/dashboard"
 */
export function apiUrl(endpoint: string): string {
  const cleanEndpoint = endpoint.startsWith("/") ? endpoint : `/${endpoint}`;
  return `${API_BASE_URL}${cleanEndpoint}`;
}
