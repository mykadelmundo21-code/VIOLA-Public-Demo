import type { FormEvent, KeyboardEvent } from "react";
import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import AiDraftEnhancer from "../../components/AiDraftEnhancer";
import ViolationEvidenceUpload from "../../components/ViolationEvidenceUpload";
import ViolationTypeSelect, {
  type ViolationTypeOption,
} from "../../components/ViolationTypeSelect";
import { getLocalDateTimeInputLimits } from "../../utils/dateTime";

import { API_BASE_URL } from "../../config/api";
import {
  INCIDENT_NARRATIVE_ERROR,
  isCoherentIncidentNarrative,
} from "../../lib/incidentNarrative";

type Student = {
  id: string | number;
  enrollment_id: string | number;
  student_id: string;
  name: string;
  grade_level: string;
  section: string;
  school_year: string;
  teacher_name?: string | null;
};

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

export default function GuidanceReportViolation() {
  const [students, setStudents] = useState<Student[]>([]);
  const [studentResultsSearch, setStudentResultsSearch] = useState("");
  const [violationTypes, setViolationTypes] = useState<ViolationTypeOption[]>([]);

  const [studentId, setStudentId] = useState("");
  const [studentSearch, setStudentSearch] = useState("");
  const [studentMenuOpen, setStudentMenuOpen] = useState(false);
  const [highlightedStudentIndex, setHighlightedStudentIndex] = useState(0);
  const [violationTypeId, setViolationTypeId] = useState("");
  const [otherViolation, setOtherViolation] = useState("");
  const [location, setLocation] = useState("");
  const [description, setDescription] = useState("");
  const [evidenceFile, setEvidenceFile] = useState<File | null>(null);
  const [date, setDate] = useState("");
  const [notifyAdviser, setNotifyAdviser] = useState(false);

  const [loadingStudents, setLoadingStudents] = useState(false);
  const [loadingTypes, setLoadingTypes] = useState(true);
  const [submitting, setSubmitting] = useState(false);

  const [error, setError] = useState("");
  const incidentAtLimits = getLocalDateTimeInputLimits();

  const selectedStudent = students.find(
    (student) => String(student.enrollment_id) === studentId,
  );
  const invalidNarrative =
    description.trim().length > 0 && !isCoherentIncidentNarrative(description);
  const narrativeError = invalidNarrative ? INCIDENT_NARRATIVE_ERROR : "";
  const showNarrativeErrorBelowField =
    Boolean(narrativeError) && error !== INCIDENT_NARRATIVE_ERROR;
  const selectedViolationType = violationTypes.find(
    (type) => String(type.id) === violationTypeId,
  );
  const isOtherViolation =
    selectedViolationType?.name.toLowerCase() === "others";
  const studentInputRef = useRef<HTMLInputElement | null>(null);

  const normalizedStudentSearch = studentSearch.trim();
  const filteredStudents =
    !studentId &&
    normalizedStudentSearch.length >= 2 &&
    studentResultsSearch === normalizedStudentSearch
      ? students
      : [];

  const selectStudent = (student: Student) => {
    setStudentId(String(student.enrollment_id));
    setStudentSearch(
      `${student.name} — ${student.student_id} — ${student.grade_level} ${student.section}`,
    );
    setLoadingStudents(false);
    setStudentMenuOpen(false);
    setHighlightedStudentIndex(0);
  };

  const handleStudentKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === "Escape") {
      setStudentMenuOpen(false);
      return;
    }

    if (event.key === "ArrowDown") {
      event.preventDefault();
      setStudentMenuOpen(true);
      setHighlightedStudentIndex((index) =>
        Math.min(index + 1, Math.max(filteredStudents.length - 1, 0)),
      );
      return;
    }

    if (event.key === "ArrowUp") {
      event.preventDefault();
      setHighlightedStudentIndex((index) => Math.max(index - 1, 0));
      return;
    }

    if (event.key === "Enter" && studentMenuOpen) {
      event.preventDefault();
      const student = filteredStudents[highlightedStudentIndex];

      if (student) {
        selectStudent(student);
      }
    }
  };

  useEffect(() => {
    const token = getAuthToken();

    const loadViolationTypes = async () => {
      try {
        if (!token) {
          throw new Error("You are not authenticated.");
        }

        const response = await fetch(
          `${API_BASE_URL}/guidance/violations/types`,
          {
            headers: {
              Accept: "application/json",
              Authorization: `Bearer ${token}`,
            },
          },
        );

        const data = await response.json();

        if (!response.ok) {
          throw new Error(data.message || "Failed to load violation types.");
        }

        setViolationTypes(Array.isArray(data.data) ? data.data : []);
      } catch (err) {
        setError(
          err instanceof Error
            ? err.message
            : "Failed to load violation types.",
        );
      } finally {
        setLoadingTypes(false);
      }
    };

    loadViolationTypes();
  }, []);

  useEffect(() => {
    const search = studentSearch.trim();

    if (studentId || search.length < 2) {
      return;
    }

    const controller = new AbortController();
    const timeout = window.setTimeout(async () => {
      try {
        const token = getAuthToken();

        if (!token) {
          setError("You are not authenticated.");
          setLoadingStudents(false);
          return;
        }

        const params = new URLSearchParams({ search });
        const response = await fetch(
          `${API_BASE_URL}/guidance/violations/students?${params.toString()}`,
          {
            headers: {
              Accept: "application/json",
              Authorization: `Bearer ${token}`,
            },
            signal: controller.signal,
          },
        );

        const data = await response.json();

        if (!response.ok) {
          throw new Error(data.message || "Failed to search students.");
        }

        if (!controller.signal.aborted) {
          setStudents(Array.isArray(data.data) ? data.data : []);
          setStudentResultsSearch(search);
        }
      } catch (err) {
        if (!controller.signal.aborted) {
          setError(
            err instanceof Error ? err.message : "Failed to search students.",
          );
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoadingStudents(false);
        }
      }
    }, 250);

    return () => {
      window.clearTimeout(timeout);
      controller.abort();
    };
  }, [studentSearch, studentId]);

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();

    setError("");
    if (!isCoherentIncidentNarrative(description)) {
      setError(INCIDENT_NARRATIVE_ERROR);
      return;
    }

    if (!selectedStudent || !violationTypeId) {
      setError(
        !selectedStudent
          ? "Please select a student from the search results."
          : "Please select a violation type.",
      );
      return;
    }

    setSubmitting(true);

    const token = getAuthToken();

    if (!token) {
      setError("You are not authenticated.");
      setSubmitting(false);
      return;
    }

    try {
      const body = new FormData();
      body.append("enrollment_id", studentId);
      body.append("violation_type_id", String(Number(violationTypeId)));
      body.append("incident_at", date);
      body.append("description", description.trim());
      body.append("notify_adviser", notifyAdviser ? "1" : "0");

      if (isOtherViolation) {
        body.append("other_violation", otherViolation.trim());
      }

      if (location.trim()) {
        body.append("location", location.trim());
      }

      if (evidenceFile) {
        body.append("evidence", evidenceFile);
      }

      const response = await fetch(`${API_BASE_URL}/guidance/violations`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
        body,
      });

      const data = await response.json();

      if (!response.ok) {
        if (response.status === 422 && data.errors) {
          const firstError = Object.values(data.errors)[0];

          if (Array.isArray(firstError)) {
            throw new Error(String(firstError[0]));
          }
        }

        throw new Error(data.message || "Failed to submit violation report.");
      }

      setStudentId("");
      setStudentSearch("");
      setLoadingStudents(false);
      setStudents([]);
      setStudentResultsSearch("");
      setViolationTypeId("");
      setOtherViolation("");
      setLocation("");
      setDescription("");
      setEvidenceFile(null);
      setDate("");
      setNotifyAdviser(false);
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Failed to submit violation report.",
      );
    } finally {
      setSubmitting(false);
    }
  };

  const handleClear = () => {
    setStudentId("");
    setStudentSearch("");
    setLoadingStudents(false);
    setStudents([]);
    setStudentResultsSearch("");
    setViolationTypeId("");
    setOtherViolation("");
    setLocation("");
    setDescription("");
    setEvidenceFile(null);
    setDate("");
    setNotifyAdviser(false);
    setError("");
  };

  return (
    <div className="viola-report-page space-y-5 sm:space-y-7">
      {/* Navigation / Header */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-2">
            <p className="text-sm font-semibold tracking-wide text-red-700 dark:text-red-400">
              Guidance Portal
            </p>
            <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-950/60 dark:text-red-300">
              Direct Office Report
            </span>
          </div>

          <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
            Report Student Violation
          </h1>

          <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
            Log an incident or violation reported directly to the Guidance Office.
          </p>
        </div>

        <div className="flex items-center gap-3">
          <Link
            to="/guidance/violations"
            className="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
          >
            ← View All Violations
          </Link>
        </div>
      </div>

      {/* Notice Banner */}
      <div className="rounded-2xl border border-red-100 bg-red-50 p-4 sm:rounded-xl sm:px-5 sm:py-4 dark:border-red-900/40 dark:bg-red-950/30">
        <div className="flex gap-3">
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-red-100 font-bold text-red-700 dark:bg-red-900/50 dark:text-red-300">
            !
          </div>

          <div>
            <p className="text-sm font-semibold text-red-900 dark:text-red-200">
              Direct Office Submission
            </p>

            <p className="mt-1 text-xs leading-relaxed text-red-700 dark:text-red-300">
              This report will be attributed as submitted by the{" "}
              <strong>Guidance Office</strong>. You can optionally inform the student&apos;s
              section adviser below if the student agreed to share the report.
            </p>
          </div>
        </div>
      </div>

      {/* Form Container */}
      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm sm:rounded-xl dark:border-gray-800 dark:bg-gray-900">
        <div className="border-b border-gray-200 px-4 py-4 sm:px-6 sm:py-5 dark:border-gray-800">
          <h2 className="font-bold text-gray-900 dark:text-white">
            Violation Details
          </h2>

          <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Search for the enrolled student and complete the incident information.
          </p>
        </div>

        <form onSubmit={handleSubmit} className="viola-report-form space-y-5 p-4 sm:space-y-6 sm:p-6">
          {/* Student Search Combobox */}
          <div className="relative">
            <label
              htmlFor="student"
              className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300"
            >
              Enrolled Student <span className="text-red-600">*</span>
            </label>

            <div className="relative">
              <input
                ref={studentInputRef}
                id="student"
                role="combobox"
                aria-expanded={studentMenuOpen}
                aria-controls="guidance-student-options"
                aria-autocomplete="list"
                value={studentSearch}
                onFocus={() => setStudentMenuOpen(true)}
                onChange={(event) => {
                  const value = event.target.value;
                  setStudentSearch(value);
                  setStudentId("");
                  setLoadingStudents(value.trim().length >= 2);
                  setStudents([]);
                  setStudentResultsSearch("");
                  setStudentMenuOpen(true);
                  setHighlightedStudentIndex(0);
                }}
                onKeyDown={handleStudentKeyDown}
                placeholder={
                  loadingStudents
                    ? "Searching enrolled students..."
                    : "Search by student name or LRN (enter at least 2 characters)..."
                }
                required
                disabled={submitting}
                className="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-10 text-base text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 sm:text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:disabled:bg-gray-900"
              />

              {studentSearch && !submitting && (
                <button
                  type="button"
                  aria-label="Clear student selection"
                  onClick={() => {
                    setStudentId("");
                    setStudentSearch("");
                    setLoadingStudents(false);
                    setStudents([]);
                    setStudentResultsSearch("");
                    setStudentMenuOpen(true);
                    studentInputRef.current?.focus();
                  }}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                >
                  ×
                </button>
              )}
            </div>

            {studentMenuOpen &&
              !studentId &&
              studentSearch.trim().length >= 2 &&
              !loadingStudents && (
              <div
                id="guidance-student-options"
                role="listbox"
                className="absolute z-20 mt-2 max-h-64 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-900"
              >
                {filteredStudents.length > 0 ? (
                  filteredStudents.map((student, index) => (
                    <button
                      key={student.enrollment_id}
                      type="button"
                      role="option"
                      aria-selected={
                        student.enrollment_id === Number(studentId)
                      }
                      onMouseDown={(event) => event.preventDefault()}
                      onClick={() => selectStudent(student)}
                      className={`block w-full rounded-md px-3 py-2 text-left text-sm ${
                        index === highlightedStudentIndex
                          ? "bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200"
                          : "text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                      }`}
                    >
                      <div className="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between">
                        <span className="font-semibold">
                          {student.name} · {student.student_id}
                        </span>
                        {student.teacher_name && (
                          <span className="text-xs text-gray-500 dark:text-gray-400">
                            Adviser: {student.teacher_name}
                          </span>
                        )}
                      </div>
                      <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">
                        {student.grade_level} · {student.section} ·{" "}
                        {student.school_year}
                      </span>
                    </button>
                  ))
                ) : (
                  <p className="px-3 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                    No matching students found.
                  </p>
                )}
              </div>
            )}

            {!loadingStudents &&
              studentSearch.trim().length < 2 &&
              students.length === 0 && (
              <p className="mt-2 text-xs text-amber-700 dark:text-amber-400">
                Start typing a student's name or LRN to search current enrollments.
              </p>
            )}
          </div>

          {/* Selected Student Card */}
          {selectedStudent && (
            <div className="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/80">
              <p className="text-xs font-semibold uppercase tracking-wide text-gray-400">
                Selected Student Profile
              </p>

              <div className="mt-3 grid gap-4 sm:grid-cols-3">
                <div>
                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    Full Name & LRN
                  </p>
                  <p className="mt-0.5 text-sm font-semibold text-gray-900 dark:text-white">
                    {selectedStudent.name}
                  </p>
                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    {selectedStudent.student_id}
                  </p>
                </div>

                <div>
                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    Grade & Section
                  </p>
                  <p className="mt-0.5 text-sm font-medium text-gray-800 dark:text-gray-200">
                    {selectedStudent.grade_level} - {selectedStudent.section}
                  </p>
                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    SY {selectedStudent.school_year}
                  </p>
                </div>

                <div>
                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    Class Adviser
                  </p>
                  <p className="mt-0.5 text-sm font-medium text-gray-800 dark:text-gray-200">
                    {selectedStudent.teacher_name || "Unassigned"}
                  </p>
                  <p className="text-xs text-gray-400 dark:text-gray-500">
                    {notifyAdviser
                      ? "✓ Will be notified (Student opted in)"
                      : "✕ Confidential (Default opt-out)"}
                  </p>
                </div>
              </div>
            </div>
          )}

          {/* Adviser Notification & Student Preference (Default Opt-Out) */}
          <div className="rounded-2xl border border-gray-200 bg-gray-50/80 p-4 sm:rounded-xl sm:p-5 dark:border-gray-800 dark:bg-gray-800/50">
            <div className="flex items-start gap-3.5">
              <div className="flex h-5 items-center">
                <input
                  id="notify_adviser"
                  name="notify_adviser"
                  type="checkbox"
                  checked={notifyAdviser}
                  onChange={(event) => setNotifyAdviser(event.target.checked)}
                  disabled={submitting}
                  className="h-4 w-4 rounded border-gray-300 text-red-600 focus:ring-red-500 dark:border-gray-700 dark:bg-gray-800"
                />
              </div>

              <div className="space-y-1">
                <label
                  htmlFor="notify_adviser"
                  className="cursor-pointer text-sm font-semibold text-gray-900 dark:text-white"
                >
                  Inform Section Advisory Teacher
                </label>

                <p className="text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                  Check this box <strong>only</strong> if the student explicitly agreed to notify their class adviser{" "}
                  {selectedStudent?.teacher_name ? (
                    <span className="font-semibold text-gray-700 dark:text-gray-300">
                      ({selectedStudent.teacher_name})
                    </span>
                  ) : null}
                  . By default, direct reports to the Guidance Office remain confidential between the student, guidance counselors, and parents.
                </p>

                {notifyAdviser && (
                  <p className="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400">
                    ⚠ The advisory teacher will receive an email and notification upon submission and will receive future case updates.
                  </p>
                )}
              </div>
            </div>
          </div>

          {/* Violation Type & Date Grid */}
          <div className="grid gap-5 sm:grid-cols-2 sm:gap-6">
            <div>
              <label
                htmlFor="violationType"
                className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300"
              >
                Violation Type <span className="text-red-600">*</span>
              </label>

              <ViolationTypeSelect
                id="violationType"
                value={violationTypeId}
                options={violationTypes}
                placeholder={
                  loadingTypes
                    ? "Loading violation types..."
                    : violationTypes.length === 0
                      ? "No violation types available"
                      : "Select violation type"
                }
                disabled={
                  loadingTypes ||
                  submitting ||
                  violationTypes.length === 0
                }
                onChange={(selectedTypeId) => {
                  setViolationTypeId(selectedTypeId);
                  setEvidenceFile(null);

                  if (
                    violationTypes.find(
                      (type) => String(type.id) === selectedTypeId,
                    )?.name.toLowerCase() !== "others"
                  ) {
                    setOtherViolation("");
                  }
                }}
              />

              {isOtherViolation && (
                <div className="mt-4">
                  <label
                    htmlFor="otherViolation"
                    className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300"
                  >
                    Specify Other Violation <span className="text-red-600">*</span>
                  </label>
                  <input
                    id="otherViolation"
                    type="text"
                    value={otherViolation}
                    onChange={(event) => setOtherViolation(event.target.value)}
                    required
                    maxLength={255}
                    disabled={submitting}
                    placeholder="Enter the violation type"
                    className="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:disabled:bg-gray-900"
                  />
                  <p className="mt-2 text-xs text-gray-400">
                    This will be saved with the incident narrative.
                  </p>
                </div>
              )}
            </div>

            <div>
              <label
                htmlFor="date"
                className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300"
              >
                Date and Time of Incident <span className="text-red-600">*</span>
              </label>

              <input
                id="date"
                type="datetime-local"
                min={incidentAtLimits.min}
                max={incidentAtLimits.max}
                value={date}
                onChange={(event) => setDate(event.target.value)}
                required
                disabled={submitting}
                className="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:disabled:bg-gray-900"
              />
              <p className="mt-2 text-xs text-gray-400 dark:text-gray-500">
                Only incidents from the past 7 days can be reported.
              </p>
            </div>
          </div>

          <ViolationEvidenceUpload
            file={evidenceFile}
            onChange={setEvidenceFile}
            disabled={submitting}
          />

          {/* Location */}
          <div>
            <label
              htmlFor="location"
              className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300"
            >
              Location of Incident <span className="text-xs text-gray-400 font-normal">(Optional)</span>
            </label>

            <input
              id="location"
              type="text"
              value={location}
              onChange={(event) => setLocation(event.target.value)}
              placeholder="e.g. Guidance Office, Hallway, Classroom, Canteen..."
              disabled={submitting}
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:disabled:bg-gray-900"
            />
          </div>

          {/* Description */}
          <div>
            <div className="mb-2 flex items-center justify-between">
              <label
                htmlFor="description"
                className="block text-sm font-semibold text-gray-700 dark:text-gray-300"
              >
                Incident Narrative / Statement <span className="text-red-600">*</span>
              </label>

              <AiDraftEnhancer
                value={description}
                onChange={setDescription}
                contextType="incident_report"
                metadata={{
                  violationType: violationTypes.find((t) => String(t.id) === violationTypeId)?.name,
                  violationCategory: violationTypes.find((t) => String(t.id) === violationTypeId)?.category ?? undefined,
                  location: location || undefined,
                  date: date,
                }}
                studentToRedact={
                  selectedStudent
                    ? {
                        name: selectedStudent.name,
                        studentId: selectedStudent.student_id,
                        gradeLevel: selectedStudent.grade_level,
                        section: selectedStudent.section,
                        adviserName: selectedStudent.teacher_name ?? undefined,
                      }
                    : null
                }
                disabled={submitting || invalidNarrative}
              />
            </div>

            <textarea
              id="description"
              value={description}
              onChange={(event) => {
                setDescription(event.target.value);
                if (error === INCIDENT_NARRATIVE_ERROR) {
                  setError("");
                }
              }}
              required
              aria-invalid={invalidNarrative}
              aria-describedby={
                showNarrativeErrorBelowField
                  ? "description-error"
                  : "description-help"
              }
              disabled={submitting}
              rows={6}
              placeholder="Detail the report, student statements, witnesses, or incident circumstances..."
              className={`w-full resize-none rounded-lg border px-4 py-3 text-sm text-gray-700 outline-none placeholder:text-gray-400 focus:ring-2 disabled:cursor-not-allowed disabled:bg-gray-100 dark:bg-gray-800 dark:text-gray-200 dark:disabled:bg-gray-900 dark:placeholder:text-gray-500 ${
                invalidNarrative
                  ? "border-red-500 focus:border-red-600 focus:ring-red-100 dark:border-red-500"
                  : "border-gray-300 focus:border-red-600 focus:ring-red-100 dark:border-gray-700"
              }`}
            />

            {showNarrativeErrorBelowField ? (
              <div
                id="description-error"
                role="alert"
                className="mt-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold leading-relaxed text-red-700 shadow-sm dark:border-red-800 dark:bg-red-950/60 dark:text-red-200"
              >
                {narrativeError}
              </div>
            ) : (
              <p id="description-help" className="mt-2 text-xs text-gray-400">
                Provide factual, objective details of the incident or disclosure.
              </p>
            )}
          </div>

          {/* Form Actions */}
          <div className="-mx-4 flex flex-col-reverse gap-2 border-t border-gray-200 bg-white px-4 py-3 sm:mx-0 sm:flex-row sm:justify-end sm:gap-3 sm:bg-transparent sm:px-0 sm:pb-0 sm:pt-6 dark:border-gray-800 dark:bg-gray-900 sm:dark:bg-transparent">
            {error && (
              <div
                role="alert"
                aria-live="assertive"
                className="rounded-xl border-2 border-red-300 bg-red-50 px-4 py-3 shadow-sm dark:border-red-800 dark:bg-red-950/70 sm:mr-auto sm:max-w-xl"
              >
                <p className="text-sm font-bold text-red-900 dark:text-red-200">
                  Report could not be submitted
                </p>
                <p className="mt-1 text-sm leading-relaxed text-red-800 dark:text-red-300">
                  {error}
                </p>
              </div>
            )}
            <button
              type="button"
              onClick={handleClear}
              disabled={submitting}
              className="min-h-12 w-full rounded-xl border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
            >
              Clear
            </button>

            <button
              type="submit"
              disabled={
                submitting ||
                loadingStudents ||
                loadingTypes ||
                students.length === 0 ||
                violationTypes.length === 0
              }
              className="min-h-12 w-full rounded-xl bg-red-700 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"
            >
              {submitting ? "Logging Report..." : "Log Violation Report"}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
