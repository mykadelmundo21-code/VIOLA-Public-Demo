import { useTenantBranding } from "../context/TenantContext";

type BrandIdentityProps = {
  compact?: boolean;
  showName?: boolean;
  showBrandName?: boolean;
  className?: string;
};

export default function BrandIdentity({
  compact = false,
  showName = true,
  showBrandName = true,
  className = "",
}: BrandIdentityProps) {
  const branding = useTenantBranding();
  const schoolName = branding.name.replace(/\s+Guidance Portal$/, "");
  const logoSize = compact ? "h-7 w-7" : "h-10 w-10";

  return (
    <div className={`flex min-w-0 flex-col items-start ${className}`}>
      <div className="flex min-w-0 items-center">
        <img
          src={`${import.meta.env.BASE_URL}viola-icon-192.png`}
          alt="VIOLA logo"
          className={`${logoSize} shrink-0 rounded-lg object-contain`}
        />
        {showBrandName && (
          <span
            className={`ml-2 font-bold tracking-wide ${compact ? "text-base" : "text-lg"}`}
          >
            VIOLA
          </span>
        )}
      </div>
      {showName && (
        <div className="mt-2 min-w-0 max-w-full leading-tight">
          <p
            className={`font-semibold ${compact ? "text-[9px]" : "text-xs"} whitespace-normal`}
          >
            {schoolName}
          </p>
          <p className="mt-0.5 text-[9px] font-medium uppercase tracking-[0.14em] text-current opacity-60">
            Violation Monitoring
          </p>
        </div>
      )}
    </div>
  );
}
