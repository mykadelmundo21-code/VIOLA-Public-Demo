import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import StatCard from "../../components/StatCard";
import SchoolLogoWatermark from "../../components/SchoolLogoWatermark";

import { API_URL } from "../../config/api";

type RecentViolation = {
  id: number;
  student: string;
  type: string;
  date: string;
  status: string;
};

type DashboardData = {
  total_students: number;
  current_school_year?: string;
  active_violations: number;
  pending_assessments: number;
  total_interventions: number;

  violation_distribution: {
    category: string;
    count: number;
    violations: {
      name: string;
      count: number;
    }[];
  }[];

  monthly_activity: {
    month: string;
    count: number;
    violations: {
      name: string;
      count: number;
    }[];
  }[];

  recent_violations: RecentViolation[];

  pending_reviews: number;
  followups: number;
};

function getMonthlyActivityLabel(monthValue: string): string {
  const [monthName] = monthValue.split(" ");
  if (monthName && Number.isNaN(Number(monthName))) {
    return monthName;
  }

  const monthNumber = Number(monthValue);
  if (Number.isInteger(monthNumber) && monthNumber >= 1 && monthNumber <= 12) {
    return new Date(2000, monthNumber - 1, 1).toLocaleString("en-US", {
      month: "long",
    });
  }

  return monthValue;
}

function formatViolationStatus(status: string): string {
  return status
    .replace(/_/g, " ")
    .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

type ChartTooltipItem = {
  name: string;
  count: number;
};

function ChartTooltip({
  title,
  count,
  color,
  items,
  position,
  percentage,
}: {
  title: string;
  count: number;
  color: string;
  items: ChartTooltipItem[];
  position: { x: number; y: number };
  percentage?: number;
}) {
  return (
    <div
      data-chart-tooltip
      role="tooltip"
      className="pointer-events-auto absolute z-50 w-72 max-w-[calc(100vw-1.5rem)] -translate-x-1/2 -translate-y-full rounded-2xl border border-violet-200/15 bg-gradient-to-br from-[#292254] via-[#1c193b] to-[#151329] p-4 text-white shadow-[0_24px_70px_rgba(17,12,43,0.48)] ring-1 ring-black/10"
      style={{ left: position.x, top: position.y }}
      onMouseMove={(event) => event.stopPropagation()}
      onWheel={(event) => event.stopPropagation()}
    >
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.16em] text-violet-200">
            <span className="h-1.5 w-1.5 rounded-full bg-fuchsia-300 shadow-[0_0_8px_rgba(232,121,249,0.9)]" />
            VIOLA insight
          </div>
          <p className="mt-1.5 truncate text-sm font-bold text-white" title={title}>
            {title}
          </p>
        </div>
        {percentage !== undefined && (
          <span className="shrink-0 rounded-full border border-white/10 bg-white/10 px-2.5 py-1 text-xs font-bold text-violet-100">
            {percentage}%
          </span>
        )}
      </div>

      <div className="mt-3 flex items-center gap-2 rounded-xl border border-white/10 bg-black/15 px-3 py-2">
        <span
          aria-hidden="true"
          className="h-2.5 w-2.5 shrink-0 rounded-full ring-2 ring-white/15"
          style={{ backgroundColor: color }}
        />
        <span className="text-sm font-semibold text-white">
          {count} {count === 1 ? "report" : "reports"}
        </span>
        <span className="ml-auto text-[10px] font-medium uppercase tracking-wide text-violet-200/80">
          {percentage === undefined ? "This month" : "Of all reports"}
        </span>
      </div>

      <div className="mt-3 border-t border-white/10 pt-2.5">
        <div className="mb-1.5 flex items-center justify-between gap-2">
          <p className="text-[10px] font-bold uppercase tracking-[0.14em] text-violet-200">
            Included violations
          </p>
          <span className="text-[10px] text-gray-400">
            {items.length} {items.length === 1 ? "type" : "types"}
          </span>
        </div>
        <ul
          className="max-h-36 space-y-1 overflow-y-auto overscroll-contain pr-1 text-xs"
          style={{ scrollbarColor: "rgba(196, 181, 253, 0.6) transparent", scrollbarWidth: "thin" }}
          aria-label="Included violation types"
        >
          {items.map((item) => (
            <li
              key={item.name}
              className="flex items-start justify-between gap-3 rounded-lg px-2 py-1.5 transition-colors hover:bg-white/5"
              title={item.name}
            >
              <span className="min-w-0 break-words leading-4 text-gray-100">
                {item.name}
              </span>
              <span className="shrink-0 rounded-md bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold tabular-nums text-violet-100">
                {item.count}
              </span>
            </li>
          ))}
        </ul>
      </div>

      <span className="absolute left-1/2 top-full -translate-x-1/2 border-x-[8px] border-t-[8px] border-x-transparent border-t-[#191632]" />
    </div>
  );
}

export default function GuidanceDashboard() {
  const [dashboard, setDashboard] =
    useState<DashboardData | null>(null);

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [hoveredDistributionIndex, setHoveredDistributionIndex] =
    useState<number | null>(null);
  const [distributionTooltipPosition, setDistributionTooltipPosition] =
    useState({ x: 96, y: 96 });
  const [hoveredMonthlyActivity, setHoveredMonthlyActivity] = useState<{
    month: string;
    count: number;
    violations: { name: string; count: number }[];
  } | null>(null);
  const [monthlyTooltipPosition, setMonthlyTooltipPosition] = useState({
    x: 0,
    y: 0,
  });

  useEffect(() => {
    const fetchDashboard = async () => {
      try {
        setLoading(true);
        setError("");

        const token =
          localStorage.getItem("viola_token") ||
          sessionStorage.getItem("viola_token");

        if (!token) {
          throw new Error(
            "Your session has expired. Please log in again.",
          );
        }

        const response = await fetch(
          `${API_URL}/guidance/dashboard`,
          {
            method: "GET",
            headers: {
              Accept: "application/json",
              Authorization: `Bearer ${token}`,
            },
          },
        );

        const result = await response.json();

        if (!response.ok) {
          if (response.status === 401) {
            throw new Error(
              "Your session has expired. Please log in again.",
            );
          }

          if (response.status === 403) {
            throw new Error(
              "You are not authorized to view the Guidance dashboard.",
            );
          }

          if (response.status >= 500) {
            throw new Error(
              "Unable to load the Guidance dashboard right now. Please try again later.",
            );
          }

          throw new Error(
            result.message ||
              "Unable to load guidance dashboard.",
          );
        }

        const data = result.data ?? result;

        setDashboard(data);
      } catch (err) {
        if (err instanceof TypeError) {
          setError(
            "Unable to connect to the Laravel server. Make sure the backend is running.",
          );
        } else if (err instanceof Error) {
          setError(err.message);
        } else {
          setError(
            "Unable to load dashboard.",
          );
        }
      } finally {
        setLoading(false);
      }
    };

    fetchDashboard();
  }, []);

  if (loading) {
    return (
      <div className="space-y-5 sm:space-y-7">

        <div>
          <p className="text-sm font-medium text-red-700 dark:text-red-400">
            Guidance Dashboard
          </p>

          <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
            Dashboard
          </h1>

          <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
            Loading student monitoring data...
          </p>
        </div>

        <div className="viola-stat-grid grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
          {[1, 2, 3, 4].map((item) => (
            <div
              key={item}
              className="h-28 animate-pulse rounded-2xl border border-gray-200 bg-white shadow-sm sm:h-32 sm:rounded-xl dark:border-gray-700 dark:bg-gray-800 dark:shadow-none"
            />
          ))}
        </div>

      </div>
    );
  }

  if (error || !dashboard) {
    return (
      <div className="space-y-7">

        <div>
          <p className="text-sm font-medium text-red-700 dark:text-red-400">
            Guidance Dashboard
          </p>

          <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
            Dashboard
          </h1>
        </div>

        <div className="rounded-xl border border-red-200 bg-red-50 p-6 dark:border-red-500/20 dark:bg-red-500/10">
          <h2 className="text-lg font-bold text-red-700 dark:text-red-400">
            Unable to load dashboard
          </h2>

          <p className="mt-2 text-sm text-red-600 dark:text-red-300">
            {error ||
              "No dashboard data was returned."}
          </p>
        </div>

      </div>
    );
  }

  const distribution =
    (dashboard.violation_distribution ?? [])
      .map((item) => ({
        category: item.category || "Uncategorized",
        count: Number(item.count) || 0,
        violations: item.violations ?? [],
      }))
      .filter((item) => item.count > 0);

  const distributionTotal = distribution.reduce(
    (total, item) => total + item.count,
    0,
  );

  const distributionColors = [
    "#b91c1c",
    "#374151",
    "#d97706",
    "#7c3aed",
    "#0284c7",
    "#059669",
    "#db2777",
    "#4f46e5",
  ];

  const monthlyActivity =
    dashboard.monthly_activity ?? [];

  const recentViolations =
    dashboard.recent_violations ?? [];

  const maxMonthlyValue =
    Math.max(
      ...monthlyActivity.map(
        (item) => Number(item.count) || 0,
      ),
      1,
    );

  return (
    <div className="space-y-7">

      {/* PAGE HEADER */}

      <div>
        <p className="text-sm font-medium text-red-700 dark:text-red-400">
          Guidance Dashboard
        </p>

        <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
          Dashboard
        </h1>

        <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
          Overview of student violation monitoring and intervention activities.
        </p>
      </div>

      {/* STATISTICS */}

      <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">

        <Link
          to="/guidance/students"
          aria-label="View active students"
          className="block cursor-pointer rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500"
        >
          <StatCard
            title="Active Students"
            value={String(
              dashboard.total_students ?? 0,
            )}
            subtitle={
              dashboard.current_school_year
                ? `Active in SY ${dashboard.current_school_year}`
                : "Active in current school year"
            }
            icon="students"
            accent="gray"
          />
        </Link>

        <Link
          to="/guidance/violations"
          aria-label="View active violations"
          className="block cursor-pointer rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500"
        >
          <StatCard
            title="Active Violations"
            value={String(
              dashboard.active_violations ?? 0,
            )}
            subtitle="Requires monitoring"
            icon="violations"
            accent="red"
          />
        </Link>

        <Link
          to="/guidance/assessments"
          aria-label="Review suggested interventions"
          className="block cursor-pointer rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500"
        >
          <StatCard
            title="Assessment Suggestions"
            value={String(
              dashboard.pending_assessments ?? 0,
            )}
            subtitle="Suggested for review"
            icon="assessments"
            accent="red"
          />
        </Link>

        <Link
          to="/guidance/interventions"
          aria-label="Open all interventions"
          className="block cursor-pointer rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500"
        >
          <StatCard
            title="Total Interventions"
            value={String(
              dashboard.total_interventions ?? 0,
            )}
            subtitle="Open and scheduled guidance actions"
            icon="interventions"
            accent="gray"
          />
        </Link>

      </div>

      {/* ANALYTICS */}

      <div className="grid min-w-0 gap-4 sm:gap-5 xl:grid-cols-2">

        {/* VIOLATION DISTRIBUTION */}

        <div className="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:rounded-xl sm:p-6 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">

          <div className="mb-6">
            <h2 className="font-bold text-gray-900 dark:text-white">
              Violation Distribution
            </h2>

            <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
              Distribution across all recorded violations
            </p>
          </div>

          <div className="flex items-center justify-center py-4">

            <div
              role="img"
              aria-label={
                distributionTotal > 0
                  ? `Violation distribution across ${distributionTotal} reports`
                  : "No violation reports to display"
              }
              className="relative flex h-48 w-48 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-700"
              onMouseLeave={(event) => {
                if (
                  event.relatedTarget instanceof Node &&
                  event.currentTarget.contains(event.relatedTarget)
                ) {
                  return;
                }
                setHoveredDistributionIndex(null);
              }}
              onMouseMove={(event) => {
                if (
                  event.target instanceof Element &&
                  event.target.closest("[data-chart-tooltip]")
                ) {
                  return;
                }
                const bounds = event.currentTarget.getBoundingClientRect();
                setDistributionTooltipPosition({
                  x: Math.min(Math.max(event.clientX - bounds.left, 80), bounds.width - 80),
                  y: Math.max(event.clientY - bounds.top, 56),
                });
              }}
            >

              {distributionTotal > 0 && (
                <svg
                  viewBox="0 0 100 100"
                  className="absolute inset-0 h-full w-full -rotate-90"
                  aria-hidden="true"
                >
                  {(() => {
                    let offset = 0;
                    const circumference = 2 * Math.PI * 42;

                    return distribution.map((item, index) => {
                      const segmentLength =
                        (item.count / distributionTotal) * circumference;
                      const segmentOffset = offset;
                      offset += segmentLength;

                      return (
                        <circle
                          key={item.category}
                          cx="50"
                          cy="50"
                          r="42"
                          fill="none"
                          stroke={distributionColors[index % distributionColors.length]}
                          strokeWidth="12"
                          strokeDasharray={`${segmentLength} ${circumference - segmentLength}`}
                          strokeDashoffset={-segmentOffset}
                          className="cursor-help transition-opacity hover:opacity-80"
                          onMouseEnter={() => setHoveredDistributionIndex(index)}
                        />
                      );
                    });
                  })()}
                </svg>
              )}

              {hoveredDistributionIndex !== null && distribution[hoveredDistributionIndex] && (
                <ChartTooltip
                  title={distribution[hoveredDistributionIndex].category}
                  count={distribution[hoveredDistributionIndex].count}
                  color={distributionColors[
                    hoveredDistributionIndex % distributionColors.length
                  ]}
                  items={distribution[hoveredDistributionIndex].violations}
                  position={distributionTooltipPosition}
                  percentage={Math.round(
                    (distribution[hoveredDistributionIndex].count /
                      distributionTotal) *
                      100,
                  )}
                />
              )}

              <div className="absolute inset-6 flex items-center justify-center rounded-full bg-white shadow-sm dark:bg-gray-800">

                <div className="text-center">

                  <p className="text-3xl font-bold text-gray-900 dark:text-white">
                    {distributionTotal}
                  </p>

                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    Reports
                  </p>

                </div>

              </div>

            </div>

          </div>

          <div className="mt-5 grid grid-cols-2 gap-3 text-sm">

            {distribution.length > 0 ? (
              distribution.map((item, index) => (
                <div
                  key={item.category}
                  className="flex items-center justify-between rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-700/60"
                >
                  <span className="flex min-w-0 items-center gap-2 text-gray-600 dark:text-gray-300">
                    <span
                      aria-hidden="true"
                      className="h-2.5 w-2.5 shrink-0 rounded-full"
                      style={{
                        backgroundColor: distributionColors[
                          index % distributionColors.length
                        ],
                      }}
                    />
                    <span className="truncate">{item.category}</span>
                  </span>

                  <span className="font-semibold text-gray-900 dark:text-white">
                    {item.count}
                  </span>
                </div>
              ))
            ) : (
              <div className="col-span-2 rounded-lg bg-gray-50 px-3 py-4 text-center text-sm text-gray-400 dark:bg-gray-700/60 dark:text-gray-500">
                No violation records available.
              </div>
            )}
          </div>
        </div>

        {/* MONTHLY ACTIVITY */}

        <section className="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:rounded-xl sm:p-6 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <div className="mb-5">
            <h2 className="font-bold text-gray-900 dark:text-white">
              Violation Activity
            </h2>
            <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
              Monthly reported violations
            </p>
          </div>

          <div
            className="relative flex h-64 items-end justify-between gap-3 border-b border-gray-200 px-2 pt-5 dark:border-gray-700"
            role="img"
            aria-label="Monthly reported violations"
            onMouseLeave={(event) => {
              if (
                event.relatedTarget instanceof Node &&
                event.currentTarget.contains(event.relatedTarget)
              ) {
                return;
              }
              setHoveredMonthlyActivity(null);
            }}
            onMouseMove={(event) => {
              if (
                event.target instanceof Element &&
                event.target.closest("[data-chart-tooltip]")
              ) {
                return;
              }
              const bounds = event.currentTarget.getBoundingClientRect();
              setMonthlyTooltipPosition({
                x: Math.min(Math.max(event.clientX - bounds.left, 80), bounds.width - 80),
                y: Math.max(event.clientY - bounds.top - 12, 56),
              });
            }}
          >
              {hoveredMonthlyActivity && (
                <ChartTooltip
                  title={getMonthlyActivityLabel(hoveredMonthlyActivity.month)}
                  count={hoveredMonthlyActivity.count}
                  color="#b91c1c"
                  items={hoveredMonthlyActivity.violations}
                  position={monthlyTooltipPosition}
                />
              )}
              {monthlyActivity.map((item) => {
                const value = Number(item.count) || 0;
                const height = (value / maxMonthlyValue) * 80;

                return (
                  <div
                    key={item.month}
                    className="flex h-full min-w-0 flex-1 flex-col items-center justify-end"
                    aria-label={`${item.month}: ${value} reports`}
                  >
                    <span
                      className="mb-2 text-xs font-semibold text-gray-600 dark:text-gray-300"
                      onMouseEnter={() =>
                        setHoveredMonthlyActivity({
                          month: item.month,
                          count: value,
                          violations: item.violations,
                        })
                      }
                    >
                      {value}
                    </span>
                    <div
                      className="w-full max-w-10 rounded-t-md bg-red-700 transition-colors hover:bg-red-800 dark:bg-red-600 dark:hover:bg-red-500"
                      style={{
                        height: `${Math.max(height, value > 0 ? 4 : 0)}%`,
                      }}
                      onMouseEnter={() =>
                        setHoveredMonthlyActivity({
                          month: item.month,
                          count: value,
                          violations: item.violations,
                        })
                      }
                    />
                  </div>
                );
              })}
          </div>
          <div className="mt-3 flex justify-between gap-3 px-2 text-xs text-gray-400 dark:text-gray-500">
                {monthlyActivity.map((item) => {
                  return (
                    <span key={item.month} aria-hidden="true">
                      {getMonthlyActivityLabel(item.month)}
                    </span>
                  );
                })}
          </div>
        </section>

      </div>

      {/* RECENT VIOLATIONS AND PENDING ACTIONS */}

      <div className="grid min-w-0 gap-4 sm:gap-5 xl:grid-cols-3">

        <section className="order-2 min-w-0 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm sm:rounded-xl xl:order-1 xl:col-span-2 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">

          <div className="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-4 sm:px-6 sm:py-5 dark:border-gray-700">
            <div>
              <h2 className="font-bold text-gray-900 dark:text-white">
                Recent Violation Reports
              </h2>
              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Latest reports submitted by faculty
              </p>
            </div>
            <a
              href="/guidance/violations"
              className="text-sm font-semibold text-red-700 transition hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
            >
              View All
            </a>
          </div>

          <div className="hidden overflow-x-auto sm:block">

          <table className="w-full min-w-[700px] text-left text-sm">

            <thead className="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 dark:bg-gray-700/60 dark:text-gray-400">

              <tr>
                <th className="px-6 py-4 font-semibold">
                  Student
                </th>

                <th className="px-6 py-4 font-semibold">
                  Violation
                </th>

                <th className="px-6 py-4 font-semibold">
                  Date
                </th>

                <th className="px-6 py-4 font-semibold">
                  Status
                </th>
              </tr>

            </thead>

            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">

              {recentViolations.length > 0 ? (
                recentViolations.map((item) => {

                  const status =
                    item.status
                      ?.toLowerCase()
                      .replace("_", " ") || "";

                  return (
                    <tr
                      key={`${item.id}-${item.date}`}
                      className="transition hover:bg-gray-50 dark:hover:bg-gray-700/40"
                    >

                      <td className="px-6 py-4 font-semibold text-gray-900 dark:text-white">
                        {item.student}
                      </td>

                      <td className="px-6 py-4 text-gray-600 dark:text-gray-300">
                        {item.type}
                      </td>

                      <td className="px-6 py-4 text-gray-500 dark:text-gray-400">
                        {item.date}
                      </td>

                      <td className="px-6 py-4">

                        <span
                          className={`inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold ${
                            status === "resolved" ||
                            status === "closed"
                              ? "bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400"
                              : status === "under review"
                                ? "bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400"
                                : "bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-400"
                          }`}
                        >
                          {formatViolationStatus(item.status)}
                        </span>

                      </td>

                    </tr>
                  );
                })
              ) : (
                <tr>
                  <td
                    colSpan={4}
                    className="px-6 py-10 text-center text-sm text-gray-400 dark:text-gray-500"
                  >
                    No violation reports available.
                  </td>
                </tr>
              )}

            </tbody>

          </table>

          </div>

          <div className="divide-y divide-gray-100 sm:hidden dark:divide-gray-700">
          {recentViolations.length > 0 ? (
            recentViolations.map((item) => (
              <article key={`${item.id}-${item.date}`} className="space-y-2.5 p-4">
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-gray-900 dark:text-white">
                      {item.student}
                    </p>
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                      {item.date}
                    </p>
                  </div>
                  <span
                    className={`shrink-0 whitespace-nowrap rounded-full px-2.5 py-1 text-[10px] font-semibold ${
                      item.status?.toLowerCase() === "resolved" ||
                      item.status?.toLowerCase() === "closed"
                        ? "bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400"
                        : item.status?.toLowerCase().replace("_", " ") === "under review"
                          ? "bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400"
                          : "bg-violet-50 text-violet-700 dark:bg-violet-500/10 dark:text-violet-300"
                    }`}
                  >
                    {formatViolationStatus(item.status)}
                  </span>
                </div>
                <p className="text-xs leading-relaxed text-gray-600 dark:text-gray-300">
                  {item.type}
                </p>
              </article>
            ))
          ) : (
            <p className="px-4 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
              No violation reports available.
            </p>
          )}
          </div>

        </section>

        <div className="viola-stat-grid order-1 grid grid-cols-2 gap-3 sm:gap-4 xl:order-2 xl:grid-cols-1">

        <div className="relative flex-1 overflow-hidden rounded-2xl border border-gray-200 bg-white p-3.5 shadow-sm sm:rounded-xl sm:p-5 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <SchoolLogoWatermark />
          <div className="relative z-10">

          <p className="text-sm text-gray-500 dark:text-gray-400">
            Pending Reviews
          </p>

          <p className="mt-2 text-2xl font-bold text-gray-900 dark:text-white">
            {dashboard.pending_reviews ?? 0}
          </p>

          <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
            Violation reports awaiting review
          </p>
          </div>
        </div>

        <Link
          to="/guidance/assessments"
          aria-label="Open assessment suggestions for review"
          className="relative block flex-1 cursor-pointer overflow-hidden rounded-2xl border border-gray-200 bg-white p-3.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 sm:rounded-xl sm:p-5 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none"
        >
          <SchoolLogoWatermark />
          <div className="relative z-10">

          <p className="text-sm text-gray-500 dark:text-gray-400">
            Assessment Suggestions
          </p>

          <p className="mt-2 text-2xl font-bold text-gray-900 dark:text-white">
            {dashboard.pending_assessments ?? 0}
          </p>

          <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
            Open suggestions for Guidance review
          </p>
          </div>
        </Link>

        <div className="relative col-span-2 flex-1 overflow-hidden rounded-2xl border border-gray-200 bg-white p-3.5 shadow-sm sm:rounded-xl sm:p-5 xl:col-span-1 dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <SchoolLogoWatermark />
          <div className="relative z-10">

          <p className="text-sm text-gray-500 dark:text-gray-400">
            Follow-ups
          </p>

          <p className="mt-2 text-2xl font-bold text-gray-900 dark:text-white">
            {dashboard.followups ?? 0}
          </p>

          <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
            Student follow-ups due
          </p>
          </div>
        </div>

        </div>
      </div>
    </div>
  );
}