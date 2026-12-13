import { useState } from "react";

import { API_BASE_URL } from "../config/api";
import {
  INCIDENT_NARRATIVE_ERROR,
  isCoherentIncidentNarrative,
} from "../lib/incidentNarrative";

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

export type AiContextType =
  | "incident_report"
  | "intervention_reason"
  | "intervention_notes";

export interface StudentRedactInfo {
  name?: string | null;
  studentId?: string | null;
  gradeLevel?: string | null;
  section?: string | null;
  adviserName?: string | null;
}

export interface AiDraftEnhancerProps {
  /** The current draft value in the parent textarea */
  value: string;
  /** Callback to update the parent textarea value */
  onChange: (newValue: string) => void;
  /** Context category: incident report, intervention reason, or notes */
  contextType: AiContextType;
  /** Context metadata (violation name, category, location, date, intervention type) */
  metadata?: {
    violationType?: string | null;
    violationCategory?: string | null;
    location?: string | null;
    date?: string | null;
    interventionType?: string | null;
    interventionStatus?: string | null;
  };
  /** Student details that must be scrubbed from the prompt */
  studentToRedact?: StudentRedactInfo | null;
  /** Disable the enhance button (e.g. while form is submitting) */
  disabled?: boolean;
  /** Optional custom button label (defaults to "Enhance Draft") */
  label?: string;
}

const STUDENT_NAME_PLACEHOLDER = "[[STUDENT_NAME]]";

function formatStudentName(name: string): string {
  return name
    .trim()
    .split(/\s+/)
    .map((part) => {
      if (/^[A-Za-z]\.?$/.test(part)) {
        return `${part.replace(".", "").toLocaleUpperCase()}.`;
      }

      return `${part.charAt(0).toLocaleUpperCase()}${part.slice(1).toLocaleLowerCase()}`;
    })
    .join(" ");
}

function replaceStudentNameWithPlaceholder(draft: string, name: string): string {
  const escapedName = name.trim().replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
  return draft.replace(new RegExp(escapedName, "giu"), STUDENT_NAME_PLACEHOLDER);
}

function restoreStudentName(
  enhancedText: string,
  placeholderCount: number,
  studentName: string,
): string | null {
  const enhancedPlaceholderCount =
    enhancedText.split(STUDENT_NAME_PLACEHOLDER).length - 1;

  let restoredText = enhancedText.split(STUDENT_NAME_PLACEHOLDER).join(studentName);
  let missingPlaceholderCount = Math.max(0, placeholderCount - enhancedPlaceholderCount);

  restoredText = restoredText.replace(/\bthe student\b/giu, (match) => {
    if (missingPlaceholderCount === 0) {
      return match;
    }

    missingPlaceholderCount -= 1;
    return studentName;
  });

  return missingPlaceholderCount === 0 &&
    !restoredText.includes(STUDENT_NAME_PLACEHOLDER)
    ? restoredText
    : null;
}

export default function AiDraftEnhancer({
  value,
  onChange,
  contextType,
  metadata = {},
  studentToRedact,
  disabled = false,
  label = "Enhance Draft",
}: AiDraftEnhancerProps) {
  const [loading, setLoading] = useState(false);
  const [previousDraft, setPreviousDraft] = useState<string | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [showSuccessBanner, setShowSuccessBanner] = useState(false);

  const validDraft =
    contextType !== "incident_report" || isCoherentIncidentNarrative(value);
  const canEnhance = value.trim().length >= 3 && validDraft && !disabled && !loading;

  const handleEnhance = async () => {
    if (!canEnhance) {
      return;
    }

    setErrorMessage(null);
    setLoading(true);

    const token = getAuthToken();

    if (!token) {
      setErrorMessage("You must be logged in to use AI enhancement.");
      setLoading(false);
      return;
    }

    // Collect terms to redact (student name, ID, grade, adviser)
    const redactTerms: string[] = [];
    if (studentToRedact) {
      if (studentToRedact.studentId) redactTerms.push(studentToRedact.studentId);
      if (studentToRedact.gradeLevel) redactTerms.push(studentToRedact.gradeLevel);
      if (studentToRedact.section) redactTerms.push(studentToRedact.section);
      if (studentToRedact.adviserName) redactTerms.push(studentToRedact.adviserName);
    }
    const studentName = studentToRedact?.name?.trim() || "";
    const draftForEnhancement = studentName
      ? replaceStudentNameWithPlaceholder(value, studentName)
      : value;

    // Filter metadata to discard empty fields
    const sanitizedMetadata: Record<string, string> = {};
    if (metadata.violationType) sanitizedMetadata.violation_type = metadata.violationType;
    if (metadata.violationCategory) sanitizedMetadata.violation_category = metadata.violationCategory;
    if (metadata.location) sanitizedMetadata.location = metadata.location;
    if (metadata.date) sanitizedMetadata.date = metadata.date;
    if (metadata.interventionType) sanitizedMetadata.intervention_type = metadata.interventionType;
    if (metadata.interventionStatus) sanitizedMetadata.intervention_status = metadata.interventionStatus;

    try {
      const response = await fetch(`${API_BASE_URL}/ai/enhance-draft`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify({
          draft: draftForEnhancement,
          context_type: contextType,
          metadata: sanitizedMetadata,
          redact_terms: redactTerms,
        }),
      });

      const data = await response.json();

      if (!response.ok) {
        throw new Error(data.message || "Failed to enhance draft. Please try again.");
      }

      if (typeof data.data?.enhanced_text === "string" && data.data.enhanced_text) {
        const enhancedText = data.data.enhanced_text;
        const placeholderCount = draftForEnhancement.split(STUDENT_NAME_PLACEHOLDER).length - 1;
        const restoredText = studentName
          ? restoreStudentName(enhancedText, placeholderCount, formatStudentName(studentName))
          : enhancedText.includes(STUDENT_NAME_PLACEHOLDER)
            ? null
            : enhancedText;

        if (restoredText === null) {
          throw new Error(
            "The AI returned a student-name placeholder that could not be safely restored. Your original text was kept.",
          );
        }

        // Save previous draft for undo capability
        setPreviousDraft(value);
        // Replace textarea content directly with enhanced text
        onChange(restoredText);
        setShowSuccessBanner(true);
      } else {
        throw new Error("No enhanced text received from AI provider.");
      }
    } catch (err) {
      setErrorMessage(
        err instanceof Error
          ? err.message
          : "An unexpected error occurred while communicating with the AI service.",
      );
    } finally {
      setLoading(false);
    }
  };

  const handleUndo = () => {
    if (previousDraft !== null) {
      onChange(previousDraft);
      setPreviousDraft(null);
      setShowSuccessBanner(false);
    }
  };

  const handleDismissSuccess = () => {
    setShowSuccessBanner(false);
  };

  return (
    <div className="flex flex-col items-end">
      {/* Enhance Button */}
      <div className="flex items-center gap-2">
        <button
          type="button"
          onClick={handleEnhance}
          disabled={!canEnhance}
          title={
            contextType === "incident_report" && !validDraft
              ? INCIDENT_NARRATIVE_ERROR
              : value.trim().length < 3
              ? "Type a brief draft first (at least 3 characters) to enhance with AI"
              : "Improves grammar and clarity without adding facts. A selected student's matching name is masked before AI processing and restored locally; other names in the draft may be sent to the configured AI provider. Review before submitting."
          }
          className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold shadow-xs transition ${
            canEnhance
              ? "border-red-200 bg-red-50 text-red-700 hover:border-red-300 hover:bg-red-100 hover:text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300 dark:hover:bg-red-900/60"
              : "cursor-not-allowed border-gray-200 bg-gray-50 text-gray-400 dark:border-gray-800 dark:bg-gray-800/40 dark:text-gray-500"
          }`}
        >
          {loading ? (
            <>
              {/* Spinner */}
              <svg
                className="h-3.5 w-3.5 animate-spin text-red-600 dark:text-red-400"
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 24 24"
              >
                <circle
                  className="opacity-25"
                  cx="12"
                  cy="12"
                  r="10"
                  stroke="currentColor"
                  strokeWidth="4"
                />
                <path
                  className="opacity-75"
                  fill="currentColor"
                  d="M4 12a8 8 0 018-8v8H4z"
                />
              </svg>
              <span>Enhancing...</span>
            </>
          ) : (
            <>
              {/* Sparkle Icon */}
              <svg
                className="h-3.5 w-3.5 text-red-600 dark:text-red-400"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                strokeWidth={2}
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z"
                />
              </svg>
              <span>{label}</span>
            </>
          )}
        </button>
      </div>

      {/* Success Banner with Undo Option */}
      {showSuccessBanner && previousDraft !== null && (
        <div className="mt-2 flex w-full items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50/90 px-3 py-1.5 text-xs text-red-900 shadow-xs dark:border-red-900/50 dark:bg-red-950/50 dark:text-red-200">
          <div className="flex items-center gap-1.5">
            <span className="font-semibold">✨ Enhanced with AI.</span>
            <span className="hidden sm:inline text-red-700/80 dark:text-red-300/80">
              Review it against your original facts.
            </span>
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={handleUndo}
              className="font-bold underline transition hover:text-red-600 dark:hover:text-red-300"
            >
              ↩ Undo
            </button>
            <button
              type="button"
              onClick={handleDismissSuccess}
              title="Dismiss notice"
              className="text-red-500 hover:text-red-800 dark:text-red-400 dark:hover:text-red-100"
            >
              ✕
            </button>
          </div>
        </div>
      )}

      {/* Error Banner */}
      {errorMessage && (
        <div className="mt-2 flex w-full items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-200">
          <p className="flex-1">
            <strong className="font-semibold">Notice:</strong> {errorMessage}
          </p>
          <button
            type="button"
            onClick={() => setErrorMessage(null)}
            className="text-amber-600 hover:text-amber-900 dark:text-amber-400 dark:hover:text-amber-100"
          >
            ✕
          </button>
        </div>
      )}
    </div>
  );
}
