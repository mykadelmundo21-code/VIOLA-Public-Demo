import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import AiDraftEnhancer from "../../components/AiDraftEnhancer";
import ViolationEvidenceGallery from "../../components/ViolationEvidenceGallery";
import ViolationEvidenceUpload from "../../components/ViolationEvidenceUpload";
import Pagination from "../../components/Pagination";
import usePagination from "../../hooks/usePagination";
import { GUIDANCE_INTERVENTION_TYPES } from "./interventionTypes";

type ViolationStatus = "reported" | "under_review" | "resolved" | "closed";

type InterventionStatus = "scheduled" | "active" | "completed";

type Violation = {
  id: string | number;
  enrollmentId: string | number | null;
  studentId: string | null;
  studentName: string;
  gradeLevel: string | null;
  section: string | null;
  violationType: string;
  category: string | null;
  date: string | null;
  incidentAt: string | null;
  location: string | null;
  description: string | null;
  hasEvidence: boolean;
  reportedBy: string;
  reportedByEmail: string | null;
  status: ViolationStatus;
  notifyAdviser?: boolean;
};

type InterventionSummary = {
  id: number;
  violationId: number;
  interventionType: string;
  status: InterventionStatus;
  followUpDate: string | null;
};

type ApiResponse<T> = {
  message?: string;
  data?: T;
  total_violations?: number;
  errors?: Record<string, string[]>;
};

type ViolationType = {
  id: number;
  name: string;
  category: string | null;
};

const ALL_VIOLATION_TYPES = "All Violation Types";

import { API_BASE_URL } from "../../config/api";

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

function clearAuthStorage(): void {
  localStorage.removeItem("viola_token");
  localStorage.removeItem("viola_user");
  localStorage.removeItem("viola_portal");

  sessionStorage.removeItem("viola_token");
  sessionStorage.removeItem("viola_user");
  sessionStorage.removeItem("viola_portal");
}

function formatStatus(status: ViolationStatus): string {
  switch (status) {
    case "under_review":
      return "Under Review";

    case "resolved":
      return "Resolved";

    case "closed":
      return "Closed";

    case "reported":
    default:
      return "Pending Review";
  }
}

function getStatusClass(status: ViolationStatus): string {
  switch (status) {
    case "resolved":
      return "bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400";

    case "closed":
      return "bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400";

    case "under_review":
      return "bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400";

    case "reported":
    default:
      return "bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-400";
  }
}

function getInitials(name: string): string {
  return name
    .split(" ")
    .filter(Boolean)
    .map((part) => part[0])
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

function formatIncidentDate(
  incidentAt: string | null,
  fallback: string | null,
): string {
  if (!incidentAt) {
    return fallback ?? "—";
  }

  const date = new Date(incidentAt);

  if (Number.isNaN(date.getTime())) {
    return fallback ?? "—";
  }

  return date.toLocaleString("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
    hour: "numeric",
    minute: "2-digit",
    timeZone: "Asia/Manila",
  });
}

export default function GuidanceViolations() {
  const [violations, setViolations] = useState<Violation[]>([]);
  const [totalViolations, setTotalViolations] = useState<number | null>(null);
  const [violationTypes, setViolationTypes] = useState<ViolationType[]>([]);

  const [interventions, setInterventions] = useState<InterventionSummary[]>([]);

  const [interventionsLoading, setInterventionsLoading] = useState(true);

  const [search, setSearch] = useState("");

  const [typeFilter, setTypeFilter] = useState(ALL_VIOLATION_TYPES);

  const [statusFilter, setStatusFilter] = useState("All");

  const [loading, setLoading] = useState(true);
  const [loadingTypes, setLoadingTypes] = useState(true);

  const [error, setError] = useState("");
  const [typeError, setTypeError] = useState("");

  const [selectedViolation, setSelectedViolation] = useState<Violation | null>(
    null,
  );

  const [updating, setUpdating] = useState(false);

  const [updateError, setUpdateError] = useState("");

  const [updateSuccess, setUpdateSuccess] = useState("");

  const [showInterventionForm, setShowInterventionForm] = useState(false);

  const [savingIntervention, setSavingIntervention] = useState(false);

  const [interventionError, setInterventionError] = useState("");

  const [interventionType, setInterventionType] = useState("Counseling");

  const [reason, setReason] = useState("");

  const [startDate, setStartDate] = useState("");

  const [followUpDate, setFollowUpDate] = useState("");

  const [interventionStatus, setInterventionStatus] =
    useState<InterventionStatus>("scheduled");

  const [caseStatus, setCaseStatus] = useState<ViolationStatus>("reported");

  const [notes, setNotes] = useState("");

  const [interventionEvidence, setInterventionEvidence] =
    useState<File | null>(null);

  const [evidenceRefreshKey, setEvidenceRefreshKey] = useState(0);

  const fetchViolations = async () => {
    setLoading(true);
    setError("");

    try {
      const token = getAuthToken();

      if (!token) {
        throw new Error("No authentication token found. Please log in again.");
      }

      const response = await fetch(`${API_BASE_URL}/guidance/violations`, {
        method: "GET",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
      });

      let result: ApiResponse<Violation[]> = {};

      try {
        result = await response.json();
      } catch {
        result = {};
      }

      if (response.status === 401 || response.status === 419) {
        clearAuthStorage();

        throw new Error("Your session has expired. Please log in again.");
      }

      if (response.status === 403) {
        throw new Error(
          "You are not authorized to access Guidance violation records.",
        );
      }

      if (!response.ok) {
        throw new Error(result.message || "Failed to load violation records.");
      }

      if (
        typeof result.total_violations !== "number" ||
        !Number.isInteger(result.total_violations) ||
        result.total_violations < 0
      ) {
        throw new Error("The total violation count response was invalid.");
      }

      setViolations(Array.isArray(result.data) ? result.data : []);
      setTotalViolations(result.total_violations);
    } catch (err) {
      if (err instanceof TypeError) {
        setError(
          "Unable to connect to the VIOLA server. Make sure the Laravel backend is running.",
        );
      } else if (err instanceof Error) {
        setError(err.message);
      } else {
        setError("Unable to load violation records.");
      }
    } finally {
      setLoading(false);
    }
  };

  const fetchInterventions = async () => {
    setInterventionsLoading(true);

    try {
      const token = getAuthToken();

      if (!token) {
        return;
      }

      const response = await fetch(`${API_BASE_URL}/guidance/interventions`, {
        method: "GET",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
      });

      let result: ApiResponse<InterventionSummary[]> = {};

      try {
        result = await response.json();
      } catch {
        result = {};
      }

      if (response.status === 401 || response.status === 419) {
        clearAuthStorage();

        throw new Error("Your session has expired. Please log in again.");
      }

      if (response.status === 403) {
        throw new Error(
          "You are not authorized to access Guidance interventions.",
        );
      }

      if (!response.ok) {
        throw new Error(
          result.message || "Failed to load intervention records.",
        );
      }

      setInterventions(Array.isArray(result.data) ? result.data : []);
    } catch {
      setInterventions([]);
    } finally {
      setInterventionsLoading(false);
    }
  };

  useEffect(() => {
    fetchViolations();
    fetchInterventions();
  }, []);

  useEffect(() => {
    let isMounted = true;

    const loadViolationTypes = async () => {
      try {
        const token = getAuthToken();
        const response = await fetch(
          `${API_BASE_URL}/guidance/violations/types`,
          {
            method: "GET",
            headers: {
              Accept: "application/json",
              Authorization: token ? `Bearer ${token}` : "",
            },
          },
        );
        const result: ApiResponse<ViolationType[]> = await response.json();

        if (response.status === 401 || response.status === 419) {
          clearAuthStorage();
          throw new Error("Your session has expired. Please log in again.");
        }

        if (response.status === 403) {
          throw new Error("You are not authorized to access violation types.");
        }

        if (!response.ok) {
          throw new Error(result.message || "Failed to load violation types.");
        }

        if (isMounted) {
          setViolationTypes(Array.isArray(result.data) ? result.data : []);
        }
      } catch (err) {
        if (isMounted) {
          setTypeError(
            err instanceof Error
              ? err.message
              : "Failed to load violation types.",
          );
        }
      } finally {
        if (isMounted) {
          setLoadingTypes(false);
        }
      }
    };

    void loadViolationTypes();

    return () => {
      isMounted = false;
    };
  }, []);

  const filteredViolations = useMemo(() => {
    const searchTerm = search.toLowerCase().trim();

    return violations.filter((violation) => {
      const matchesSearch =
        !searchTerm ||
        violation.studentName.toLowerCase().includes(searchTerm) ||
        (violation.studentId ?? "").toLowerCase().includes(searchTerm) ||
        violation.violationType.toLowerCase().includes(searchTerm);

      const matchesType =
        typeFilter === ALL_VIOLATION_TYPES ||
        violation.violationType === typeFilter;

      const matchesStatus =
        statusFilter === "All" ||
        formatStatus(violation.status) === statusFilter;

      return matchesSearch && matchesType && matchesStatus;
    });
  }, [violations, search, typeFilter, statusFilter]);
  const violationPagination = usePagination(filteredViolations);

  const pendingReview = violations.filter(
    (item) => item.status === "reported",
  ).length;

  const underReview = violations.filter(
    (item) => item.status === "under_review",
  ).length;

  const resolvedViolations = violations.filter(
    (item) => item.status === "resolved",
  ).length;

  const resetInterventionForm = () => {
    setInterventionType("Counseling");
    setReason("");
    setStartDate(new Date().toISOString().split("T")[0]);
    setFollowUpDate("");
    setInterventionStatus("scheduled");
    setCaseStatus("reported");
    setNotes("");
    setInterventionEvidence(null);
  };

  const handleReview = (violation: Violation) => {
    setSelectedViolation(violation);
    setCaseStatus(violation.status);

    setUpdateError("");
    setUpdateSuccess("");

    setInterventionError("");

    setShowInterventionForm(false);

    resetInterventionForm();
  };

  const closeModal = () => {
    if (updating || savingIntervention) {
      return;
    }

    setSelectedViolation(null);

    setShowInterventionForm(false);

    setUpdateError("");
    setUpdateSuccess("");

    setInterventionError("");

    resetInterventionForm();
  };

  const handleCaseStatusChange = async (nextStatus: ViolationStatus) => {
    if (!selectedViolation) {
      return;
    }

    if (nextStatus === selectedViolation.status) {
      setCaseStatus(nextStatus);
      return;
    }

    if (nextStatus === "reported" && selectedViolation.status !== "reported") {
      setUpdateError("A reviewed case cannot be returned to Pending Review.");
      setCaseStatus(selectedViolation.status);
      return;
    }

    if (nextStatus === "closed" && selectedViolation.status !== "closed") {
      const existing = selectedViolation
        ? (interventions.find(
            (intervention) => intervention.violationId === selectedViolation.id,
          ) ?? null)
        : null;

      if (existing && existing.status !== "completed") {
        setUpdateError("Complete the intervention before closing this case.");
        setCaseStatus(selectedViolation.status);
        return;
      }
    }

    setUpdating(true);
    setUpdateError("");
    setUpdateSuccess("");

    try {
      const token = getAuthToken();

      if (!token) {
        throw new Error("No authentication token found. Please log in again.");
      }

      const response = await fetch(
        `${API_BASE_URL}/guidance/violations/${selectedViolation.id}`,
        {
          method: "PUT",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            Authorization: `Bearer ${token}`,
          },
          body: JSON.stringify({
            status: nextStatus,
          }),
        },
      );

      let result: ApiResponse<Violation> = {};

      try {
        result = await response.json();
      } catch {
        result = {};
      }

      if (response.status === 401 || response.status === 419) {
        clearAuthStorage();
        throw new Error("Your session has expired. Please log in again.");
      }

      if (response.status === 403) {
        throw new Error("You are not authorized to update violation records.");
      }

      if (!response.ok) {
        throw new Error(
          result.message || "Failed to update the violation status.",
        );
      }

      const updatedViolation = result.data;
      const finalStatus = updatedViolation?.status ?? nextStatus;

      setViolations((current) =>
        current.map((item) =>
          item.id === selectedViolation.id
            ? {
                ...item,
                ...(updatedViolation ?? {}),
                status: finalStatus,
              }
            : item,
        ),
      );

      setSelectedViolation((current) =>
        current
          ? {
              ...current,
              ...(updatedViolation ?? {}),
              status: finalStatus,
            }
          : null,
      );

      setCaseStatus(finalStatus);

      setUpdateSuccess(`Case status changed to ${formatStatus(finalStatus)}.`);

      await fetchViolations();
    } catch (err) {
      if (err instanceof TypeError) {
        setUpdateError("Unable to connect to the VIOLA server.");
      } else if (err instanceof Error) {
        setUpdateError(err.message);
      } else {
        setUpdateError("Unable to update the violation.");
      }

      setCaseStatus(selectedViolation.status);
    } finally {
      setUpdating(false);
    }
  };

  const existingIntervention = selectedViolation
    ? (interventions.find(
        (intervention) => intervention.violationId === selectedViolation.id,
      ) ?? null)
    : null;

  const handleCreateIntervention = () => {
    if (!selectedViolation) {
      return;
    }

    if (existingIntervention) {
      window.location.href = `/guidance/interventions?edit=${existingIntervention.id}`;

      return;
    }

    if (selectedViolation.status !== "under_review") {
      setInterventionError(
        "The violation must be under review before creating an intervention.",
      );

      return;
    }

    if (!selectedViolation.enrollmentId) {
      setInterventionError("Student enrollment record could not be identified.");

      return;
    }

    resetInterventionForm();

    setInterventionError("");

    setShowInterventionForm(true);
  };

  const handleSaveIntervention = async () => {
    if (!selectedViolation) {
      return;
    }

    if (!selectedViolation.enrollmentId) {
      setInterventionError("Student enrollment record could not be identified.");

      return;
    }

    if (existingIntervention) {
      window.location.href = `/guidance/interventions?edit=${existingIntervention.id}`;

      return;
    }

    if (selectedViolation.status !== "under_review") {
      setInterventionError(
        "The violation must be under review before creating an intervention.",
      );

      return;
    }

    if (!startDate) {
      setInterventionError("Please select a start date.");

      return;
    }

    if (followUpDate && followUpDate < startDate) {
      setInterventionError(
        "Follow-up date cannot be earlier than the start date.",
      );

      return;
    }

    setSavingIntervention(true);
    setInterventionError("");

    try {
      const token = getAuthToken();

      if (!token) {
        throw new Error("No authentication token found. Please log in again.");
      }

      const body = new FormData();
      body.append("enrollment_id", String(selectedViolation.enrollmentId));
      body.append("violation_id", String(selectedViolation.id));
      body.append("intervention_type", interventionType);
      body.append("reason", reason.trim());
      body.append("start_date", startDate);
      body.append("follow_up_date", followUpDate);
      body.append("status", interventionStatus);
      body.append("notes", notes.trim());

      if (interventionEvidence) {
        body.append("evidence", interventionEvidence);
      }

      const response = await fetch(`${API_BASE_URL}/guidance/interventions`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
        body,
      });

      let result: ApiResponse<unknown> = {};

      try {
        result = await response.json();
      } catch {
        result = {};
      }

      if (response.status === 401 || response.status === 419) {
        clearAuthStorage();

        throw new Error("Your session has expired. Please log in again.");
      }

      if (response.status === 403) {
        throw new Error("You are not authorized to create interventions.");
      }

      if (response.status === 422) {
        if (result.errors) {
          const validationMessages = Object.values(result.errors)
            .flat()
            .join(" ");

          throw new Error(
            validationMessages || "Please check the intervention details.",
          );
        }

        throw new Error(
          result.message || "The intervention details are invalid.",
        );
      }

      if (!response.ok) {
        throw new Error(result.message || "Failed to save the intervention.");
      }

      await fetchInterventions();
      setEvidenceRefreshKey((current) => current + 1);

      setShowInterventionForm(false);

      resetInterventionForm();
    } catch (err) {
      if (err instanceof TypeError) {
        setInterventionError("Unable to connect to the VIOLA server.");
      } else if (err instanceof Error) {
        setInterventionError(err.message);
      } else {
        setInterventionError("Unable to save the intervention.");
      }
    } finally {
      setSavingIntervention(false);
    }
  };

  return (
    <div className="space-y-7">
      {/* Header */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p className="text-sm font-medium text-red-700 dark:text-red-400">
            Student Discipline
          </p>

          <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
            Violations
          </h1>

          <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
            Review and monitor reported student violations.
          </p>
        </div>

        <div>
          <Link
            to="/guidance/report-violation"
            className="inline-flex items-center gap-2 rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800"
          >
            <span className="text-base font-bold leading-none">+</span>
            <span>Report Violation</span>
          </Link>
        </div>
      </div>

      {/* Error */}
      {error && (
        <div className="rounded-xl border border-red-200 bg-red-50 px-5 py-4 dark:border-red-500/20 dark:bg-red-500/10">
          <p className="font-semibold text-red-800 dark:text-red-400">
            Unable to load violations
          </p>

          <p className="mt-1 text-sm text-red-700 dark:text-red-300">{error}</p>
        </div>
      )}

      {typeError && (
        <div className="rounded-xl border border-red-200 bg-red-50 px-5 py-4 dark:border-red-500/20 dark:bg-red-500/10">
          <p className="font-semibold text-red-800 dark:text-red-400">
            Unable to load violation types
          </p>
          <p className="mt-1 text-sm text-red-700 dark:text-red-300">
            {typeError}
          </p>
        </div>
      )}

      {/* Statistics */}
      <div className="viola-stat-grid grid grid-cols-2 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Total Violations
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading || totalViolations === null ? "—" : totalViolations}
          </p>

          <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
            Includes closed cases in Archive
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Pending Review
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading ? "—" : pendingReview}
          </p>

          <p className="mt-1 text-xs text-red-600 dark:text-red-400">
            Awaiting Guidance review
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Under Review
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading ? "—" : underReview}
          </p>

          <p className="mt-1 text-xs text-amber-600 dark:text-amber-400">
            Currently being reviewed
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Resolved
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading ? "—" : resolvedViolations}
          </p>

          <p className="mt-1 text-xs text-green-600 dark:text-green-400">
            Completed cases
          </p>
        </div>
      </div>

      {/* Filters and Table */}
      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:shadow-none">
        <div className="border-b border-gray-200 p-5 dark:border-gray-700">
          <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div className="relative w-full xl:w-[560px] xl:shrink-0">
              <svg
                className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400 dark:text-gray-500"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
              >
                <circle cx="11" cy="11" r="8" />

                <path d="m21 21-4.3-4.3" />
              </svg>

              <input
                type="text"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Search student or violation..."
                className="w-full rounded-lg border border-gray-300 bg-white py-2.5 pl-10 pr-4 text-sm text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder:text-gray-500 dark:focus:border-red-500 dark:focus:ring-red-500/20"
              />
            </div>

            <div className="flex w-full flex-col gap-3 sm:flex-row xl:w-[560px] xl:shrink-0">
              <select
                value={typeFilter}
                onChange={(event) => setTypeFilter(event.target.value)}
                disabled={loadingTypes || Boolean(typeError)}
                className="min-w-0 flex-1 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:focus:border-red-500 dark:focus:ring-red-500/20"
              >
                <option value={ALL_VIOLATION_TYPES}>
                  {loadingTypes ? "Loading violation types..." : ALL_VIOLATION_TYPES}
                </option>
                {violationTypes.map((type) => (
                  <option key={type.id} value={type.name}>
                    {type.name}
                  </option>
                ))}
              </select>

              <select
                value={statusFilter}
                onChange={(event) => setStatusFilter(event.target.value)}
                className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:focus:border-red-500 dark:focus:ring-red-500/20 sm:w-[206px] sm:shrink-0"
              >
                <option value="All">All Status</option>

                <option value="Pending Review">Pending Review</option>

                <option value="Under Review">Under Review</option>

                <option value="Resolved">Resolved</option>
              </select>
            </div>
          </div>
        </div>

        <div className="hidden overflow-x-auto sm:block">
          <table className="w-full min-w-250 text-left text-sm">
            <thead className="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 dark:bg-gray-700/60 dark:text-gray-400">
              <tr>
                <th className="px-6 py-4 font-semibold">Student</th>

                <th className="px-6 py-4 font-semibold">Violation</th>

                <th className="px-6 py-4 font-semibold">Grade & Section</th>

                <th className="px-6 py-4 font-semibold">Date</th>

                <th className="px-6 py-4 font-semibold">Reported By</th>

                <th className="px-6 py-4 font-semibold">Status</th>

                <th className="px-6 py-4 text-right font-semibold">Action</th>
              </tr>
            </thead>

            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
              {loading ? (
                <tr>
                  <td
                    colSpan={7}
                    className="px-6 py-14 text-center text-gray-500 dark:text-gray-400"
                  >
                    Loading violation records...
                  </td>
                </tr>
              ) : filteredViolations.length > 0 ? (
                violationPagination.pageItems.map((violation) => (
                  <tr
                    key={violation.id}
                    className="transition hover:bg-gray-50 dark:hover:bg-gray-700/40"
                  >
                    <td className="px-6 py-4">
                      <div className="flex items-center gap-3">
                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-800 text-xs font-bold text-white dark:bg-gray-700">
                          {getInitials(violation.studentName)}
                        </div>

                        <div>
                          <p className="font-semibold text-gray-900 dark:text-white">
                            {violation.studentName}
                          </p>

                          <p className="mt-0.5 text-xs text-gray-400 dark:text-gray-500">
                            {violation.studentId ?? "No student ID"}
                          </p>
                        </div>
                      </div>
                    </td>

                    <td className="px-6 py-4">
                      <p className="font-medium text-gray-800 dark:text-gray-200">
                        {violation.violationType}
                      </p>

                      {violation.category && (
                        <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                          {violation.category}
                        </p>
                      )}
                    </td>

                    <td className="px-6 py-4 text-gray-600 dark:text-gray-300">
                      {violation.gradeLevel
                        ? `${violation.gradeLevel} - ${violation.section ?? ""}`
                        : "—"}
                    </td>

                    <td className="px-6 py-4 text-gray-500 dark:text-gray-400">
                      {violation.date ?? "—"}
                    </td>

                    <td className="px-6 py-4 text-gray-600 dark:text-gray-300">
                      {violation.reportedBy}
                    </td>

                    <td className="px-6 py-4">
                      <span
                        className={`inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold ${getStatusClass(
                          violation.status,
                        )}`}
                      >
                        {formatStatus(violation.status)}
                      </span>
                    </td>

                    <td className="px-6 py-4 text-right">
                      <button
                        type="button"
                        onClick={() => handleReview(violation)}
                        className="font-semibold text-red-700 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                      >
                        Review
                      </button>
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={7} className="px-6 py-14 text-center">
                    <p className="font-semibold text-gray-700 dark:text-gray-300">
                      No violations found
                    </p>

                    <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                      No records match the current filters.
                    </p>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        <div className="divide-y divide-gray-100 sm:hidden dark:divide-gray-700">
          {loading ? (
            <p className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
              Loading violation records...
            </p>
          ) : filteredViolations.length === 0 ? (
            <div className="px-4 py-10 text-center">
              <p className="font-semibold text-gray-700 dark:text-gray-300">
                No violations found
              </p>
              <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                No records match the current filters.
              </p>
            </div>
          ) : (
            violationPagination.pageItems.map((violation) => (
              <article key={violation.id} className="space-y-3 p-4">
                <div className="flex items-start gap-3">
                  <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-800 text-xs font-bold text-white dark:bg-gray-700">
                    {getInitials(violation.studentName)}
                  </div>
                  <div className="min-w-0 flex-1">
                    <p className="break-words font-semibold text-gray-900 dark:text-white">
                      {violation.studentName}
                    </p>
                    <p className="mt-0.5 text-xs text-gray-400 dark:text-gray-500">
                      {violation.studentId ?? "No student ID"}
                      {violation.gradeLevel &&
                        ` · ${violation.gradeLevel} - ${violation.section ?? ""}`}
                    </p>
                  </div>
                  <span
                    className={`shrink-0 rounded-full px-2.5 py-1 text-[10px] font-semibold ${getStatusClass(
                      violation.status,
                    )}`}
                  >
                    {formatStatus(violation.status)}
                  </span>
                </div>

                <div className="rounded-lg bg-gray-50 p-3 dark:bg-gray-700/50">
                  <p className="break-words text-sm font-semibold text-gray-800 dark:text-gray-200">
                    {violation.violationType}
                  </p>
                  {violation.category && (
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                      {violation.category}
                    </p>
                  )}
                </div>

                <div className="grid grid-cols-2 gap-3 text-xs">
                  <div className="min-w-0">
                    <p className="text-gray-400 dark:text-gray-500">Date</p>
                    <p className="mt-1 break-words font-medium text-gray-700 dark:text-gray-300">
                      {violation.date ?? "—"}
                    </p>
                  </div>
                  <div className="min-w-0">
                    <p className="text-gray-400 dark:text-gray-500">Reported by</p>
                    <p className="mt-1 break-words font-medium text-gray-700 dark:text-gray-300">
                      {violation.reportedBy}
                    </p>
                  </div>
                </div>

                <button
                  type="button"
                  onClick={() => handleReview(violation)}
                  className="viola-mobile-action"
                >
                  Review Violation
                </button>
              </article>
            ))
          )}
        </div>

        <Pagination {...violationPagination.pagination} />
      </div>

      {/* Review Modal */}
      {selectedViolation && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 dark:bg-black/70"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              closeModal();
            }
          }}
        >
          <div className="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white shadow-2xl dark:bg-gray-800">
            {/* Modal Header */}
            <div className="flex items-start justify-between border-b border-gray-200 px-6 py-5 dark:border-gray-700">
              <div>
                <p className="text-sm font-medium text-red-700 dark:text-red-400">
                  Violation Review
                </p>

                <h2 className="mt-1 text-xl font-bold text-gray-900 dark:text-white">
                  Review Violation Report
                </h2>

                <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                  Review the submitted information before taking action.
                </p>
              </div>

              <button
                type="button"
                onClick={closeModal}
                disabled={updating || savingIntervention}
                className="flex h-9 w-9 items-center justify-center rounded-lg text-xl text-gray-400 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-50 dark:hover:bg-gray-700 dark:hover:text-white"
              >
                ×
              </button>
            </div>

            <div className="space-y-6 px-6 py-6">
              {/* Student */}
              <div className="rounded-xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-700 dark:bg-gray-700/50">
                <p className="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                  Student
                </p>

                <div className="mt-3 flex items-center gap-3">
                  <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gray-800 text-sm font-bold text-white dark:bg-gray-700">
                    {getInitials(selectedViolation.studentName)}
                  </div>

                  <div>
                    <p className="font-bold text-gray-900 dark:text-white">
                      {selectedViolation.studentName}
                    </p>

                    <p className="text-sm text-gray-500 dark:text-gray-400">
                      {selectedViolation.studentId ?? "No student ID"}
                    </p>
                  </div>
                </div>

                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Grade & Section
                    </p>

                    <p className="mt-1 font-semibold text-gray-800 dark:text-gray-200">
                      {selectedViolation.gradeLevel
                        ? `${selectedViolation.gradeLevel} - ${
                            selectedViolation.section ?? ""
                          }`
                        : "—"}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Current Status
                    </p>

                    <span
                      className={`mt-1 inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold ${getStatusClass(
                        selectedViolation.status,
                      )}`}
                    >
                      {formatStatus(selectedViolation.status)}
                    </span>
                  </div>
                </div>
              </div>

              {/* Case Status */}
              <div className="rounded-xl border-2 border-violet-300 bg-violet-50/60 p-5 shadow-sm dark:border-violet-400/40 dark:bg-violet-500/5">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <label
                      htmlFor="case-status"
                      className="text-sm font-bold uppercase tracking-wider text-violet-800 dark:text-violet-300"
                    >
                      Case Status
                    </label>
                    <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                      Update the overall violation case status. Intervention
                      status is managed separately.
                    </p>
                  </div>

                  <select
                    id="case-status"
                    value={caseStatus}
                    onChange={(event) =>
                      handleCaseStatusChange(
                        event.target.value as ViolationStatus,
                      )
                    }
                    disabled={updating || savingIntervention}
                    className="w-full cursor-pointer rounded-lg border-2 border-violet-500 bg-white px-4 py-3 text-sm font-bold text-gray-900 shadow-sm outline-none transition focus:border-violet-600 focus:ring-4 focus:ring-violet-200 disabled:cursor-not-allowed disabled:opacity-60 dark:border-violet-400 dark:bg-gray-800 dark:text-gray-100 dark:focus:border-violet-300 dark:focus:ring-violet-500/20 sm:w-56"
                  >
                    <option value="reported">Pending Review</option>
                    <option value="under_review">Under Review</option>
                    <option value="resolved">Resolved</option>
                    <option value="closed">Closed</option>
                  </select>
                </div>
              </div>

              {/* Violation Details */}
              <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                  Violation Details
                </p>

                <div className="mt-3 grid gap-5 sm:grid-cols-2">
                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Violation Type
                    </p>

                    <p className="mt-1 font-semibold text-gray-900 dark:text-white">
                      {selectedViolation.violationType}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Category
                    </p>

                    <p className="mt-1 text-gray-700 dark:text-gray-300">
                      {selectedViolation.category ?? "—"}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Incident Date
                    </p>

                    <p className="mt-1 text-gray-700 dark:text-gray-300">
                      {formatIncidentDate(
                        selectedViolation.incidentAt,
                        selectedViolation.date,
                      )}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Location
                    </p>

                    <p className="mt-1 text-gray-700 dark:text-gray-300">
                      {selectedViolation.location ?? "—"}
                    </p>
                  </div>
                </div>
              </div>

              {/* Description */}
              <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                  Description
                </p>

                <div className="mt-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                  <p className="whitespace-pre-wrap text-sm leading-6 text-gray-700 dark:text-gray-300">
                    {selectedViolation.description ||
                      "No description was provided."}
                  </p>
                </div>
              </div>

              <div>
                <p className="mb-3 text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                  Supporting Evidence
                </p>
                <ViolationEvidenceGallery
                  key={evidenceRefreshKey}
                  violationId={selectedViolation.id}
                  allowUpload={
                    selectedViolation.status === "under_review" &&
                    Boolean(existingIntervention)
                  }
                />
              </div>

              {/* Report Information */}
              <div className="rounded-xl border border-gray-200 p-5 dark:border-gray-700">
                <p className="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                  Report Information
                </p>

                <div className="mt-3 grid gap-4 sm:grid-cols-2">
                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Reported By
                    </p>

                    <p className="mt-1 font-semibold text-gray-800 dark:text-gray-200">
                      {selectedViolation.reportedBy}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs text-gray-400 dark:text-gray-500">
                      Email
                    </p>

                    <p className="mt-1 break-all text-sm text-gray-600 dark:text-gray-300">
                      {selectedViolation.reportedByEmail ?? "—"}
                    </p>
                  </div>

                  {selectedViolation.reportedBy === "Guidance Office" && (
                    <div className="mt-2 border-t border-gray-100 pt-3 dark:border-gray-700/60 sm:col-span-2">
                      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                          <p className="text-xs font-medium text-gray-700 dark:text-gray-300">
                            Class Adviser Informed
                          </p>
                          <p className="text-xs text-gray-500 dark:text-gray-400">
                            {selectedViolation.notifyAdviser
                              ? "Student agreed to inform their class adviser. The adviser receives case updates."
                              : "Confidential report: Student opted out of informing their class adviser."}
                          </p>
                        </div>
                        <span
                          className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-semibold ${
                            selectedViolation.notifyAdviser
                              ? "bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400"
                              : "bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                          }`}
                        >
                          {selectedViolation.notifyAdviser ? "✓ Adviser Informed" : "Confidential (Opted Out)"}
                        </span>
                      </div>
                    </div>
                  )}
                </div>
              </div>

              {/* Pending Review */}
              {selectedViolation.status === "reported" && (
                <div className="rounded-xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-500/20 dark:bg-amber-500/10">
                  <p className="font-semibold text-amber-800 dark:text-amber-400">
                    This case is awaiting Guidance review.
                  </p>

                  <p className="mt-1 text-sm text-amber-700 dark:text-amber-300">
                    Start the review before recording an intervention.
                  </p>
                </div>
              )}

              {/* Under Review */}
              {selectedViolation.status === "under_review" && (
                <div className="rounded-xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-700 dark:bg-gray-700/50">
                  {!showInterventionForm ? (
                    <>
                      <p className="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                        Guidance Action
                      </p>

                      <h3 className="mt-1 text-lg font-bold text-gray-900 dark:text-white">
                        Case is Under Review
                      </h3>

                      {existingIntervention ? (
                        <>
                          <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            An intervention has already been recorded for this
                            case.
                          </p>

                          <div className="mt-4 rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                              <div>
                                <p className="text-xs text-gray-400 dark:text-gray-500">
                                  Current Intervention
                                </p>

                                <p className="mt-1 font-semibold text-gray-900 dark:text-white">
                                  {existingIntervention.interventionType}
                                </p>
                              </div>

                              <div>
                                <p className="text-xs text-gray-400 dark:text-gray-500">
                                  Status
                                </p>

                                <p className="mt-1 font-semibold capitalize text-gray-800 dark:text-gray-200">
                                  {existingIntervention.status}
                                </p>
                              </div>
                            </div>
                          </div>
                        </>
                      ) : (
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                          Record the appropriate intervention based on the
                          Guidance review.
                        </p>
                      )}
                    </>
                  ) : (
                    <>
                      <div className="flex items-start justify-between">
                        <div>
                          <p className="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                            Guidance Action
                          </p>

                          <h3 className="mt-1 text-lg font-bold text-gray-900 dark:text-white">
                            Record Intervention
                          </h3>
                        </div>

                        <button
                          type="button"
                          disabled={savingIntervention}
                          onClick={() => {
                            setShowInterventionForm(false);

                            setInterventionError("");
                          }}
                          className="text-sm font-semibold text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                        >
                          Cancel
                        </button>
                      </div>

                      <div className="mt-5 space-y-5">
                        {/* Intervention Type */}
                        <div>
                          <label className="text-sm font-semibold text-gray-700 dark:text-gray-200">
                            Intervention Type
                          </label>

                          <select
                            value={interventionType}
                            onChange={(event) =>
                              setInterventionType(event.target.value)
                            }
                            disabled={savingIntervention}
                            className="mt-2 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:focus:border-red-500 dark:focus:ring-red-500/20"
                          >
                            {GUIDANCE_INTERVENTION_TYPES.map((type) => (
                              <option key={type} value={type}>
                                {type}
                              </option>
                            ))}
                          </select>
                        </div>

                        {/* Reason */}
                        <div>
                          <div className="flex items-center justify-between">
                            <label className="text-sm font-semibold text-gray-700 dark:text-gray-200">
                              Reason
                            </label>
                            <AiDraftEnhancer
                              value={reason}
                              onChange={setReason}
                              contextType="intervention_reason"
                              metadata={{
                                violationType: selectedViolation?.violationType,
                                violationCategory: selectedViolation?.category,
                                interventionType: interventionType,
                                interventionStatus: interventionStatus,
                              }}
                              studentToRedact={
                                selectedViolation
                                  ? {
                                      name: selectedViolation.studentName,
                                      studentId: selectedViolation.studentId,
                                      gradeLevel: selectedViolation.gradeLevel,
                                      section: selectedViolation.section,
                                    }
                                  : null
                              }
                              disabled={savingIntervention}
                            />
                          </div>

                          <textarea
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            disabled={savingIntervention}
                            rows={3}
                            placeholder="Enter the reason for the intervention..."
                            className="mt-2 w-full resize-none rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-800 outline-none placeholder:text-gray-400 focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:placeholder:text-gray-500 dark:focus:border-red-500 dark:focus:ring-red-500/20"
                          />
                        </div>

                        {/* Dates */}
                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <label className="text-sm font-semibold text-gray-700 dark:text-gray-200">
                              Start Date
                            </label>

                            <input
                              type="date"
                              value={startDate}
                              onChange={(event) =>
                                setStartDate(event.target.value)
                              }
                              disabled={savingIntervention}
                              className="mt-2 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:focus:border-red-500 dark:focus:ring-red-500/20"
                            />
                          </div>

                          <div>
                            <label className="text-sm font-semibold text-gray-700 dark:text-gray-200">
                              Follow-up Date
                            </label>

                            <input
                              type="date"
                              value={followUpDate}
                              min={startDate || undefined}
                              onChange={(event) =>
                                setFollowUpDate(event.target.value)
                              }
                              disabled={savingIntervention}
                              className="mt-2 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:focus:border-red-500 dark:focus:ring-red-500/20"
                            />
                          </div>
                        </div>

                        {/* Intervention Status */}
                        <div>
                          <label className="text-sm font-semibold text-gray-700 dark:text-gray-200">
                            Intervention Status
                          </label>

                          <select
                            value={interventionStatus}
                            onChange={(event) =>
                              setInterventionStatus(
                                event.target.value as InterventionStatus,
                              )
                            }
                            disabled={savingIntervention}
                            className="mt-2 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:focus:border-red-500 dark:focus:ring-red-500/20"
                          >
                            <option value="scheduled">Scheduled</option>

                            <option value="active">Active</option>

                            <option value="completed">Completed</option>
                          </select>
                        </div>

                        {/* Notes */}
                        <div>
                          <div className="flex items-center justify-between">
                            <label className="text-sm font-semibold text-gray-700 dark:text-gray-200">
                              Notes
                            </label>
                            <AiDraftEnhancer
                              value={notes}
                              onChange={setNotes}
                              contextType="intervention_notes"
                              metadata={{
                                violationType: selectedViolation?.violationType,
                                violationCategory: selectedViolation?.category,
                                interventionType: interventionType,
                                interventionStatus: interventionStatus,
                                date: followUpDate || startDate || undefined,
                              }}
                              studentToRedact={
                                selectedViolation
                                  ? {
                                      name: selectedViolation.studentName,
                                      studentId: selectedViolation.studentId,
                                      gradeLevel: selectedViolation.gradeLevel,
                                      section: selectedViolation.section,
                                    }
                                  : null
                              }
                              disabled={savingIntervention}
                            />
                          </div>

                          <textarea
                            value={notes}
                            onChange={(event) => setNotes(event.target.value)}
                            disabled={savingIntervention}
                            rows={3}
                            placeholder="Additional Guidance notes..."
                            className="mt-2 w-full resize-none rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-800 outline-none placeholder:text-gray-400 focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:placeholder:text-gray-500 dark:focus:border-red-500 dark:focus:ring-red-500/20"
                          />
                        </div>

                        <ViolationEvidenceUpload
                          inputId="interventionEvidence"
                          file={interventionEvidence}
                          onChange={setInterventionEvidence}
                          disabled={savingIntervention}
                          title="Upload Photo or Video"
                          description="Add supporting evidence to this intervention. Files are stored with the case for review."
                        />

                        {interventionError && (
                          <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 dark:border-red-500/20 dark:bg-red-500/10">
                            <p className="text-sm font-semibold text-red-800 dark:text-red-400">
                              {interventionError}
                            </p>
                          </div>
                        )}

                      </div>
                    </>
                  )}
                </div>
              )}

              {updateSuccess && (
                <div className="rounded-xl border border-green-200 bg-green-50 px-4 py-3 dark:border-green-500/20 dark:bg-green-500/10">
                  <p className="text-sm font-semibold text-green-800 dark:text-green-400">
                    {updateSuccess}
                  </p>
                </div>
              )}

              {updateError && (
                <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 dark:border-red-500/20 dark:bg-red-500/10">
                  <p className="text-sm font-semibold text-red-800 dark:text-red-400">
                    {updateError}
                  </p>
                </div>
              )}
            </div>

            {/* Footer */}
            <div className="flex flex-col-reverse gap-3 border-t border-gray-200 px-6 py-5 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between">
              <button
                type="button"
                onClick={closeModal}
                disabled={updating || savingIntervention}
                className="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
              >
                Close
              </button>

              <div className="flex flex-col gap-3 sm:flex-row">
                {selectedViolation.status === "under_review" &&
                  !showInterventionForm && (
                    <button
                      type="button"
                      onClick={handleCreateIntervention}
                      disabled={interventionsLoading}
                      className="rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-red-600 dark:hover:bg-red-500"
                    >
                      {interventionsLoading
                        ? "Loading..."
                        : existingIntervention
                          ? "Update Intervention"
                          : "Create Intervention"}
                    </button>
                  )}

                {selectedViolation.status === "under_review" &&
                  showInterventionForm && (
                    <button
                      type="button"
                      onClick={handleSaveIntervention}
                      disabled={savingIntervention}
                      className="rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-red-800 disabled:opacity-60 dark:bg-red-600 dark:hover:bg-red-500"
                    >
                      {savingIntervention ? "Saving..." : "Save Intervention"}
                    </button>
                  )}

                {selectedViolation.status === "resolved" && (
                  <div className="rounded-lg bg-green-50 px-5 py-2.5 text-sm font-semibold text-green-700 dark:bg-green-500/10 dark:text-green-400">
                    Case Resolved
                  </div>
                )}

                {selectedViolation.status === "closed" && (
                  <div className="rounded-lg bg-gray-100 px-5 py-2.5 text-sm font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                    Case Closed
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
