import { useEffect, useMemo, useState } from "react";
import ViolationEvidenceReview from "../../components/ViolationEvidenceReview";
import Pagination from "../../components/Pagination";
import usePagination from "../../hooks/usePagination";

import { API_BASE_URL } from "../../config/api";

type Violation = {
  id: string | number;
  enrollmentId?: number | null;
  studentId: string;
  studentName: string;
  gradeLevel: string | null;
  section: string | null;
  schoolYear?: string | null;
  violationType: string;
  category: string | null;
  reportSource?: string;
  date: string | null;
  incidentAt: string | null;
  location: string | null;
  description: string;
  hasEvidence: boolean;
  status: "reported" | "under_review" | "resolved" | "closed" | string;
  createdAt: string | null;
  updatedAt: string | null;
};

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

function statusLabel(status: string): string {
  switch (status) {
    case "reported":
      return "For Review";

    case "under_review":
      return "Under Review";

    case "resolved":
      return "Resolved";

    case "closed":
      return "Closed";

    default:
      return status
        .replaceAll("_", " ")
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
  }
}

function statusClass(status: string): string {
  switch (status) {
    case "reported":
      return "bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400";

    case "under_review":
      return "bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400";

    case "resolved":
      return "bg-green-50 text-green-700 dark:bg-green-950/40 dark:text-green-400";

    case "closed":
      return "bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300";

    default:
      return "bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300";
  }
}

function getInitials(name: string): string {
  return (name || "Unknown Student")
    .split(" ")
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join("");
}

function formatUpdatedAt(
  value: string | null,
): { date: string; time: string } | null {
  if (!value) {
    return null;
  }

  const updatedAt = new Date(value);

  if (Number.isNaN(updatedAt.getTime())) {
    return { date: value, time: "" };
  }

  const date = updatedAt.toLocaleDateString("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
  });
  const time = updatedAt.toLocaleTimeString("en-US", {
    hour: "numeric",
    minute: "2-digit",
  });

  return { date, time };
}

export default function TeacherViolationHistory() {
  const [violations, setViolations] = useState<Violation[]>([]);

  const [search, setSearch] = useState("");

  const [statusFilter, setStatusFilter] = useState("All");

  const [loading, setLoading] = useState(true);

  const [error, setError] = useState("");

  const loadViolations = async () => {
    const token = getAuthToken();

    if (!token) {
      setError("You are not authenticated.");
      setLoading(false);
      return;
    }

    try {
      setLoading(true);
      setError("");

      const response = await fetch(`${API_BASE_URL}/teacher/violations`, {
        method: "GET",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
      });

      const result = await response.json();

      if (!response.ok) {
        throw new Error(result.message || "Unable to load violation history.");
      }

      setViolations(Array.isArray(result.data) ? result.data : []);
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Unable to load violation history.",
      );
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadViolations();
  }, []);

  const filteredViolations = useMemo(() => {
    const term = search.trim().toLowerCase();

    return violations.filter((violation) => {
      const matchesSearch =
        !term ||
        violation.studentName.toLowerCase().includes(term) ||
        violation.studentId.toLowerCase().includes(term) ||
        violation.violationType.toLowerCase().includes(term);

      const matchesStatus =
        statusFilter === "All" ||
        statusLabel(violation.status) === statusFilter;

      return matchesSearch && matchesStatus;
    });
  }, [violations, search, statusFilter]);
  const violationPagination = usePagination(filteredViolations);

  return (
    <div className="space-y-7">
      <div>
        <p className="text-sm font-medium text-red-700 dark:text-red-400">
          Teacher Portal
        </p>

        <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
          Violation History
        </h1>

        <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
          Monitor your reports and direct Guidance reports shared with you, including
          their latest status.
        </p>
      </div>

      {error && (
        <div className="rounded-xl border border-red-200 bg-red-50 px-5 py-4 dark:border-red-900/50 dark:bg-red-950/30">
          <p className="font-semibold text-red-700 dark:text-red-400">
            Unable to load violation history
          </p>

          <p className="mt-1 text-sm text-red-600 dark:text-red-300">{error}</p>
        </div>
      )}

      <div className="viola-stat-grid grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Total Reports
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading ? "—" : violations.length}
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Needs Review
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading
              ? "—"
              : violations.filter(
                  (item) =>
                    item.status === "reported" ||
                    item.status === "under_review",
                ).length}
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Resolved / Closed
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading
              ? "—"
              : violations.filter(
                  (item) =>
                    item.status === "resolved" || item.status === "closed",
                ).length}
          </p>
        </div>
      </div>

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <div className="flex flex-col gap-4 border-b border-gray-200 p-5 dark:border-gray-800 md:flex-row md:items-center md:justify-between">
          <div className="relative w-full md:max-w-md">
            <input
              type="text"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              placeholder="Search student or violation..."
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <select
            value={statusFilter}
            onChange={(event) => setStatusFilter(event.target.value)}
            className="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
          >
            <option value="All">All Status</option>

            <option value="For Review">For Review</option>

            <option value="Under Review">Under Review</option>

            <option value="Resolved">Resolved</option>

            <option value="Closed">Closed</option>
          </select>
        </div>

        <div className="hidden overflow-x-auto sm:block">
          <table className="w-full min-w-[1200px] table-fixed text-left text-sm">
            <colgroup>
              <col className="w-[17%]" />
              <col className="w-[19%]" />
              <col className="w-[10%]" />
              <col className="w-[11%]" />
              <col className="w-[15%]" />
              <col className="w-[11%]" />
              <col className="w-[17%]" />
            </colgroup>
            <thead className="bg-gray-50 text-[11px] uppercase tracking-[0.12em] text-gray-500 dark:bg-gray-800/70 dark:text-gray-400">
              <tr>
                <th className="whitespace-nowrap px-3 py-4 font-semibold">Student</th>

                <th className="whitespace-nowrap px-3 py-4 font-semibold">Violation</th>

                <th className="whitespace-nowrap px-3 py-4 font-semibold">Reported By</th>

                <th className="whitespace-nowrap px-3 py-4 font-semibold">Incident Date</th>

                <th className="px-3 py-4 font-semibold">Description</th>

                <th className="whitespace-nowrap px-3 py-4 font-semibold">Status</th>

                <th className="px-3 py-4 font-semibold">Last Updated</th>
              </tr>
            </thead>

            <tbody className="divide-y divide-gray-100 dark:divide-gray-800/80">
              {loading ? (
                <tr>
                  <td
                    colSpan={7}
                    className="px-6 py-14 text-center text-sm text-gray-400"
                  >
                    Loading violation history...
                  </td>
                </tr>
              ) : filteredViolations.length > 0 ? (
                violationPagination.pageItems.map((violation) => {
                  const updatedAt = formatUpdatedAt(violation.updatedAt);

                  return (
                    <tr
                      key={violation.id}
                      className="transition-colors hover:bg-violet-50/40 dark:hover:bg-violet-950/10"
                    >
                      <td className="align-top px-3 py-5">
                        <div className="flex items-center gap-3">
                          <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-800 text-xs font-bold text-white dark:bg-gray-700">
                            {getInitials(violation.studentName) || "US"}
                          </div>

                          <div className="min-w-0">
                            <p className="font-semibold text-gray-900 dark:text-white">
                              {violation.studentName}
                            </p>

                            <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                              {violation.studentId}
                            </p>

                            <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                              {[violation.gradeLevel, violation.section]
                                .filter(Boolean)
                                .join(" - ") || "Enrollment details unavailable"}
                            </p>
                          </div>
                        </div>
                      </td>

                      <td className="align-top px-3 py-5">
                        <p className="font-semibold leading-5 text-gray-900 dark:text-gray-100">
                          {violation.violationType}
                        </p>

                        {violation.category && (
                          <span className="mt-2 inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-[11px] font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            {violation.category}
                          </span>
                        )}
                      </td>

                      <td className="align-top px-3 py-5">
                        <span className="inline-flex max-w-full whitespace-nowrap rounded-full border border-gray-200 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                          {violation.reportSource === "Guidance Office"
                            ? "Guidance Office"
                            : "You"}
                        </span>
                      </td>

                      <td className="align-top whitespace-nowrap px-3 py-5 text-sm text-gray-700 dark:text-gray-300">
                        {violation.date || "—"}
                      </td>

                      <td className="align-top px-3 py-5 text-gray-600 dark:text-gray-300">
                        {violation.hasEvidence ? (
                          <div>
                            <p className="line-clamp-3 leading-5">
                              {violation.description || "No description provided."}
                            </p>
                            <div className="mt-3">
                              <ViolationEvidenceReview violationId={violation.id} />
                            </div>
                          </div>
                        ) : (
                          <p className="line-clamp-3 leading-5">
                            {violation.description || "No description provided."}
                          </p>
                        )}
                      </td>

                      <td className="align-top px-3 py-5">
                        <span
                          className={`inline-flex whitespace-nowrap rounded-full px-3 py-1.5 text-xs font-semibold ${statusClass(
                            violation.status,
                          )}`}
                        >
                          {statusLabel(violation.status)}
                        </span>
                      </td>

                      <td className="align-top px-3 py-5">
                        {updatedAt ? (
                          <div className="text-xs font-medium text-gray-700 dark:text-gray-300">
                            <p className="whitespace-nowrap">{updatedAt.date}</p>
                            {updatedAt.time && (
                              <p className="mt-1 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {updatedAt.time}
                              </p>
                            )}
                          </div>
                        ) : (
                          <p className="text-xs text-gray-500 dark:text-gray-400">—</p>
                        )}

                        <p
                          className="mt-2 truncate text-[10px] leading-4 text-gray-400 dark:text-gray-500"
                          title={`Record #${violation.id}`}
                        >
                          Record #{violation.id}
                        </p>
                      </td>
                    </tr>
                  );
                })
              ) : (
                <tr>
                  <td colSpan={7} className="px-6 py-14 text-center">
                    <p className="font-semibold text-gray-700 dark:text-gray-200">
                      No violation reports found
                    </p>

                    <p className="mt-1 text-xs text-gray-400">
                      Your reports and direct Guidance reports shared with you will appear here.
                    </p>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        <div className="divide-y divide-gray-100 sm:hidden dark:divide-gray-800">
          {loading ? (
            <p className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
              Loading violation history...
            </p>
          ) : filteredViolations.length === 0 ? (
            <div className="px-4 py-10 text-center">
              <p className="font-semibold text-gray-700 dark:text-gray-200">
                No violation reports found
              </p>
              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Your reports and direct Guidance reports shared with you will appear here.
              </p>
            </div>
          ) : (
            violationPagination.pageItems.map((violation) => {
              const updatedAt = formatUpdatedAt(violation.updatedAt);

              return (
                <article key={violation.id} className="space-y-3 p-4">
                  <div className="flex items-start gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-800 text-xs font-bold text-white dark:bg-gray-700">
                      {getInitials(violation.studentName) || "US"}
                    </div>
                    <div className="min-w-0 flex-1">
                      <p className="break-words font-semibold text-gray-900 dark:text-white">
                        {violation.studentName}
                      </p>
                      <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {violation.studentId}
                      </p>
                      <p className="mt-0.5 text-xs text-gray-400 dark:text-gray-500">
                        {[violation.gradeLevel, violation.section]
                          .filter(Boolean)
                          .join(" - ") || "Enrollment details unavailable"}
                      </p>
                    </div>
                    <span
                      className={`shrink-0 rounded-full px-2.5 py-1 text-[10px] font-semibold ${statusClass(
                        violation.status,
                      )}`}
                    >
                      {statusLabel(violation.status)}
                    </span>
                  </div>

                  <div className="rounded-lg bg-gray-50 p-3 dark:bg-gray-800">
                    <p className="break-words text-sm font-semibold text-gray-900 dark:text-white">
                      {violation.violationType}
                    </p>
                    {violation.category && (
                      <span className="mt-2 inline-flex max-w-full break-words rounded-full bg-gray-100 px-2.5 py-1 text-[11px] font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                        {violation.category}
                      </span>
                    )}
                  </div>

                  <div className="grid grid-cols-2 gap-3 text-xs">
                    <div>
                      <p className="text-gray-400 dark:text-gray-500">
                        Reported by
                      </p>
                      <p className="mt-1 font-medium text-gray-700 dark:text-gray-300">
                        {violation.reportSource === "Guidance Office"
                          ? "Guidance Office"
                          : "You"}
                      </p>
                    </div>
                    <div>
                      <p className="text-gray-400 dark:text-gray-500">
                        Incident date
                      </p>
                      <p className="mt-1 break-words font-medium text-gray-700 dark:text-gray-300">
                        {violation.date || "—"}
                      </p>
                    </div>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-gray-500 dark:text-gray-400">
                      Description
                    </p>
                    <p className="mt-1 break-words text-sm leading-5 text-gray-700 dark:text-gray-300">
                      {violation.description || "No description provided."}
                    </p>
                    {violation.hasEvidence && (
                      <div className="mt-2">
                        <ViolationEvidenceReview violationId={violation.id} />
                      </div>
                    )}
                  </div>

                  <div className="border-t border-gray-100 pt-3 text-xs dark:border-gray-700">
                    <p className="font-medium text-gray-700 dark:text-gray-300">
                      Last updated: {updatedAt?.date || "—"}
                      {updatedAt?.time ? ` · ${updatedAt.time}` : ""}
                    </p>
                    <p className="mt-1 text-gray-400 dark:text-gray-500">
                      Record #{violation.id}
                    </p>
                  </div>
                </article>
              );
            })
          )}
        </div>

        <Pagination {...violationPagination.pagination} />
      </div>
    </div>
  );
}
