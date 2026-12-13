export interface TenantBranding {
  id: string;
  name: string;
  shortName: string;
  primaryColor?: string;
  faviconUrl?: string;
}

export const DEFAULT_BRANDING: TenantBranding = {
  id: "sinalhan-shs",
  name: "Sinalhan Integrated High School Guidance Portal",
  shortName: "SSHS",
  faviconUrl: `${import.meta.env.BASE_URL}viola-favicon.png`,
};

export const TENANT_REGISTRY: Record<string, TenantBranding> = {
  "sinalhan-shs": {
    id: "sinalhan-shs",
    name: "Sinalhan Integrated High School Guidance Portal",
    shortName: "SSHS",
    faviconUrl: `${import.meta.env.BASE_URL}viola-favicon.png`,
  },
};
