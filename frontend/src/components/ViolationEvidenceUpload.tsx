import { useEffect, useState, type ChangeEvent } from "react";

type ViolationEvidenceUploadProps = {
  inputId?: string;
  file: File | null;
  onChange: (file: File | null) => void;
  disabled?: boolean;
  title?: string;
  description?: string;
  actionLabel?: string;
  actionDisabled?: boolean;
  actionLoading?: boolean;
  onAction?: () => void | Promise<void>;
};

const MAX_FILE_SIZE = 2 * 1024 * 1024;
const ALL_EVIDENCE_TYPES =
  "image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm";

export default function ViolationEvidenceUpload({
  inputId = "violationEvidence",
  file,
  onChange,
  disabled = false,
  title = "Upload Photo or Video",
  description = "Add a photo or video to help document this violation.",
  actionLabel,
  actionDisabled = false,
  actionLoading = false,
  onAction,
}: ViolationEvidenceUploadProps) {
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!file) {
      setPreviewUrl(null);
      setPreviewOpen(false);
      return;
    }

    const url = URL.createObjectURL(file);
    setPreviewUrl(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);

  const handleChange = (event: ChangeEvent<HTMLInputElement>) => {
    const selectedFile = event.currentTarget.files?.[0] ?? null;
    setError("");

    if (selectedFile && selectedFile.size > MAX_FILE_SIZE) {
      event.currentTarget.value = "";
      onChange(null);
      setError("The file must be 2 MB or smaller.");
      return;
    }

    onChange(selectedFile);
  };

  return (
    <div className="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/40">
      <div className="mb-1.5 flex flex-wrap items-center gap-2">
        <label
          htmlFor={inputId}
          className="text-sm font-semibold text-gray-800 dark:text-gray-100"
        >
          {title}
        </label>
      </div>

      {description && (
        <p className="mb-2 text-xs text-gray-500 dark:text-gray-400">
          {description}
        </p>
      )}

      <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
        <input
          id={inputId}
          type="file"
          accept={ALL_EVIDENCE_TYPES}
          disabled={disabled}
          onChange={handleChange}
          aria-describedby="violationEvidenceHelp"
          className="min-w-0 flex-1 text-xs text-gray-700 file:mr-3 file:rounded-md file:border file:border-gray-200 file:bg-white file:px-2.5 file:py-1.5 file:text-xs file:font-medium file:text-gray-700 dark:text-gray-300 dark:file:border-gray-600 dark:file:bg-gray-800 dark:file:text-gray-200"
        />
        {actionLabel && onAction && (
          <button
            type="button"
            onClick={onAction}
            disabled={disabled || actionDisabled || actionLoading}
            className="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 transition hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
          >
            {actionLoading ? "Adding..." : actionLabel}
          </button>
        )}
      </div>

      <p id="violationEvidenceHelp" className="mt-1.5 text-[11px] text-gray-500 dark:text-gray-400">
        Maximum file size: 2 MB. Do not upload intimate or sexual images or
        videos.
      </p>

      {error && (
        <p role="alert" className="mt-2 text-sm text-red-600 dark:text-red-400">
          {error}
        </p>
      )}

      {file && previewUrl && (
        <button
          type="button"
          onClick={() => setPreviewOpen(true)}
          className="mt-3 flex max-w-full items-center gap-3 rounded-lg border border-gray-200 p-2 text-left hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800"
          aria-label={`Review selected evidence: ${file.name}`}
        >
          {file.type.startsWith("image/") ? (
            <img
              src={previewUrl}
              alt="Selected supporting evidence preview"
              className="h-16 w-16 rounded-md object-cover"
            />
          ) : (
            <span className="flex h-16 w-16 items-center justify-center rounded-md bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-200">
              VIDEO
            </span>
          )}
          <span className="min-w-0">
            <span className="block truncate text-sm font-medium text-gray-800 dark:text-gray-200">
              {file.name}
            </span>
            <span className="text-xs text-violet-700 dark:text-violet-300">
              Click to review
            </span>
          </span>
        </button>
      )}

      {previewOpen && file && previewUrl && (
        <div
          role="dialog"
          aria-modal="true"
          aria-label="Review selected supporting evidence"
          className="fixed inset-0 z-[70] flex items-center justify-center bg-black/75 p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              setPreviewOpen(false);
            }
          }}
        >
          <div className="relative max-h-[90vh] max-w-[90vw] rounded-xl bg-white p-3 dark:bg-gray-900">
            <button
              type="button"
              onClick={() => setPreviewOpen(false)}
              className="absolute right-2 top-2 z-10 rounded-full bg-black/70 px-3 py-1 text-sm font-semibold text-white"
              aria-label="Close evidence preview"
            >
              Close
            </button>
            {file.type.startsWith("video/") ? (
              <video
                src={previewUrl}
                controls
                className="max-h-[82vh] max-w-[85vw] rounded-lg"
              />
            ) : (
              <img
                src={previewUrl}
                alt="Supporting evidence"
                className="max-h-[82vh] max-w-[85vw] rounded-lg object-contain"
              />
            )}
          </div>
        </div>
      )}
    </div>
  );
}
