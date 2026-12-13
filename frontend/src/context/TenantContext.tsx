import React, { createContext, useContext, useEffect, useState } from "react";
import { type TenantBranding } from "../config/tenants";
import { getCurrentTenantBranding } from "../lib/tenantResolver";

const TenantContext = createContext<TenantBranding>(getCurrentTenantBranding());

export const TenantProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [branding] = useState<TenantBranding>(getCurrentTenantBranding());

  useEffect(() => {
    if (branding.faviconUrl) {
      const favicon = document.querySelector<HTMLLinkElement>("link[rel*='icon']");
      if (favicon) {
        favicon.href = branding.faviconUrl;
      }
    }
  }, [branding]);

  return (
    <TenantContext.Provider value={branding}>
      {children}
    </TenantContext.Provider>
  );
};

export const useTenantBranding = () => useContext(TenantContext);
