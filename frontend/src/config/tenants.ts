export interface TenantBranding {
  id: string;
  primaryColor?: string;
  faviconUrl?: string;
}

export const DEFAULT_BRANDING: TenantBranding = {
  id: "viola",
  faviconUrl: `${import.meta.env.BASE_URL}viola-favicon.png`,
};
