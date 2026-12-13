import NavigationIcon, {
  type NavigationIconName,
} from "./NavigationIcon";
import SchoolLogoWatermark from "./SchoolLogoWatermark";

type StatCardProps = {
  title: string;
  value: string;
  subtitle: string;
  icon: NavigationIconName;
  accent?: "red" | "gray";
};

export default function StatCard({
  title,
  value,
  subtitle,
  icon,
  accent = "red",
}: StatCardProps) {
  return (
    <div className="relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-3.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md sm:rounded-xl sm:p-5 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none dark:hover:bg-gray-750 dark:hover:shadow-md">
      <SchoolLogoWatermark />
      <div className="relative z-10 flex h-full flex-col-reverse items-start justify-between gap-3 sm:flex-row sm:gap-0">
        <div>
          <p className="max-w-[12rem] text-xs font-semibold leading-tight text-gray-500 sm:text-sm dark:text-gray-400">
            {title}
          </p>

          <p className="mt-2 text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl dark:text-white">
            {value}
          </p>

          <p className="mt-1 line-clamp-2 text-[10px] leading-snug text-gray-500 sm:text-xs dark:text-gray-400">
            {subtitle}
          </p>
        </div>

        <div
          className={`flex h-9 w-9 items-center justify-center rounded-xl sm:h-11 sm:w-11 sm:rounded-lg ${
            accent === "red"
              ? "bg-violet-50 text-violet-700 dark:bg-violet-500/10 dark:text-violet-300"
              : "bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300"
          }`}
        >
          <NavigationIcon name={icon} className="h-5 w-5 sm:h-6 sm:w-6" />
        </div>
      </div>
    </div>
  );
}