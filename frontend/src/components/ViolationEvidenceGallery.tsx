import { useEffect, useState } from "react";
import { API_BASE_URL } from "../config/api";
import ViolationEvidenceUpload from "./ViolationEvidenceUpload";

type EvidenceMetadata = {
  id: string | null;
  source: "report" | "investigation";
  originalName: string | null;
  uploadedBy: string;
  uploadedAt: string | null;
};

type EvidencePreview = EvidenceMetadata & {
  url: string;
  isVideo: boolean;
};

type ViolationEvidenceGalleryProps = {
  violationId: string | number;
  allowUpload?: boolean;
  uploadOnSelect?: boolean;
  uploadTitle?: string;
  uploadDescription?: string;
  additionalEvidenceLabel?: string;
};

const MAX_FILE_SIZE = 2 * 1024 * 1024;
const ACCEPTED_EVIDENCE_TYPES = [
  "image/jpeg",
  "image/png",
  "image/webp",
  "video/mp4",
  "video/quicktime",
  "video/webm",
];

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

function formatDateTime(value: string | null): string {
  if (!value) {
    return "Date unavailable";
  }

  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? value
    : date.toLocaleString("en-US", {
        year: "numeric",
        month: "short",
        day: "2-digit",
        hour: "numeric",
        minute: "2-digit",
        timeZone: "Asia/Manila",
      });
}

function isAbortError(error: unknown): boolean {
  return error instanceof DOMException && error.name === "AbortError";
}

export default function ViolationEvidenceGallery({
  violationId,
  allowUpload = false,
  uploadOnSelect = false,
  uploadTitle = "Upload Photo or Video",
  uploadDescription,
  additionalEvidenceLabel = "Investigation",
}: ViolationEvidenceGalleryProps) {
  const [evidence, setEvidence] = useState<EvidencePreview[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState("");
  const [selectedEvidence, setSelectedEvidence] =
    useState<EvidencePreview | null>(null);
  const [refreshKey, setRefreshKey] = useState(0);
  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [uploadError, setUploadError] = useState("");
  const [uploadSuccess, setUploadSuccess] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    const objectUrls: string[] = [];

    const loadEvidence = async () => {
      setLoading(true);
      setLoadError("");
      setEvidence([]);
      setSelectedEvidence(null);

      const token = getAuthToken();
      if (!token) {
        setLoadError("You are not authenticated.");
        setLoading(false);
        return;
      }

      try {
        const encodedViolationId = encodeURIComponent(String(violationId));
        const listResponse = await fetch(
          `${API_BASE_URL}/guidance/violations/${encodedViolationId}/evidence`,
          {
            headers: {
              Accept: "application/json",
              Authorization: `Bearer ${token}`,
            },
            signal: controller.signal,
          },
        );
        const listResult = (await listResponse.json()) as {
          data?: unknown;
          message?: string;
        };

        if (!listResponse.ok) {
          throw new Error(listResult.message || "Unable to load evidence.");
        }

        if (!Array.isArray(listResult.data)) {
          throw new Error("The evidence response was invalid.");
        }

        const metadata = listResult.data.map((item): EvidenceMetadata => {
          if (!item || typeof item !== "object") {
            throw new Error("The evidence response was invalid.");
          }

          const record = item as Record<string, unknown>;
          if (
            record.source !== "report" &&
            record.source !== "investigation"
          ) {
            throw new Error("The evidence response was invalid.");
          }

          const id =
            typeof record.id === "string" && record.id.length > 0
              ? record.id
              : null;
          if (record.source === "investigation" && !id) {
            throw new Error("The evidence response was invalid.");
          }

          return {
            id,
            source: record.source,
            originalName:
              typeof record.originalName === "string"
                ? record.originalName
                : null,
            uploadedBy:
              typeof record.uploadedBy === "string"
                ? record.uploadedBy
                : "Unknown",
            uploadedAt:
              typeof record.uploadedAt === "string"
                ? record.uploadedAt
                : null,
          };
        });

        const previews = await Promise.all(
          metadata.map(async (item): Promise<EvidencePreview> => {
            const filePath =
              item.source === "report"
                ? `/violations/${encodedViolationId}/evidence`
                : `/guidance/violations/${encodedViolationId}/evidence/${encodeURIComponent(item.id ?? "")}`;
            const fileResponse = await fetch(`${API_BASE_URL}${filePath}`, {
              headers: {
                Accept: "*/*",
                Authorization: `Bearer ${token}`,
              },
              signal: controller.signal,
            });

            if (!fileResponse.ok) {
              throw new Error(
                item.originalName
                  ? `Unable to load ${item.originalName}.`
                  : "Unable to load supporting evidence.",
              );
            }

            const file = await fileResponse.blob();
            const url = URL.createObjectURL(file);
            if (controller.signal.aborted) {
              URL.revokeObjectURL(url);
            } else {
              objectUrls.push(url);
            }

            return {
              ...item,
              url,
              isVideo: file.type.startsWith("video/"),
            };
          }),
        );

        if (!controller.signal.aborted) {
          setEvidence(previews);
        }
      } catch (caught) {
        if (!isAbortError(caught)) {
          setLoadError(
            caught instanceof Error
              ? caught.message
              : "Unable to load supporting evidence.",
          );
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoading(false);
        }
      }
    };

    loadEvidence();

    return () => {
      controller.abort();
      objectUrls.forEach((url) => URL.revokeObjectURL(url));
    };
  }, [refreshKey, violationId]);

  const uploadEvidence = async (fileToUpload = uploadFile) => {
    if (!fileToUpload) {
      setUploadError("Choose a photo or video to add.");
      return;
    }

    const token = getAuthToken();
    if (!token) {
      setUploadError("You are not authenticated.");
      return;
    }

    setUploading(true);
    setUploadError("");
    setUploadSuccess("");

    try {
      const formData = new FormData();
      formData.append("evidence", fileToUpload);
      const response = await fetch(
        `${API_BASE_URL}/guidance/violations/${encodeURIComponent(String(violationId))}/evidence`,
        {
          method: "POST",
          headers: {
            Accept: "application/json",
            Authorization: `Bearer ${token}`,
          },
          body: formData,
        },
      );
      const result = (await response.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (!response.ok) {
        const firstError = Object.values(result.errors ?? {})[0]?.[0];
        throw new Error(
          firstError || result.message || "Unable to add investigation evidence.",
        );
      }

      setUploadFile(null);
      setUploadSuccess(result.message || "Evidence added successfully.");
      setRefreshKey((current) => current + 1);
    } catch (caught) {
      setUploadError(
        caught instanceof Error
          ? caught.message
          : "Unable to add investigation evidence.",
      );
    } finally {
      setUploading(false);
    }
  };

  const handleFileChange = (file: File | null) => {
    setUploadError("");
    setUploadSuccess("");

    if (!file) {
      setUploadFile(null);
      return;
    }

    if (file.size > MAX_FILE_SIZE) {
      setUploadFile(null);
      setUploadError("The file must be 2 MB or smaller.");
      return;
    }

    if (!ACCEPTED_EVIDENCE_TYPES.includes(file.type)) {
      setUploadFile(null);
      setUploadError("Choose a JPG, PNG, WebP, MP4, MOV, or WebM file.");
      return;
    }

    setUploadFile(file);

    if (uploadOnSelect) {
      void uploadEvidence(file);
    }
  };

  return (
    <div className="space-y-4">
      {allowUpload && (
        <div className="space-y-2">
          <ViolationEvidenceUpload
            key={refreshKey}
            file={uploadFile}
            onChange={handleFileChange}
            disabled={uploading}
            title={uploadTitle}
            description={
              uploadDescription ??
              "Add photos or videos found during the investigation. They will be stored with this case for review."
            }
            actionLabel={uploadOnSelect ? undefined : "Add evidence"}
            actionDisabled={!uploadFile}
            actionLoading={uploading}
            onAction={uploadOnSelect ? undefined : uploadEvidence}
          />
          {uploading && (
            <p role="status" className="text-sm text-gray-500 dark:text-gray-400">
              Saving intervention evidence...
            </p>
          )}
          {uploadError && (
            <p role="alert" className="mt-2 text-sm text-red-600 dark:text-red-400">
              {uploadError}
            </p>
          )}
          {uploadSuccess && (
            <p role="status" className="mt-2 text-sm text-green-700 dark:text-green-400">
              {uploadSuccess}
            </p>
          )}
        </div>
      )}

      {loading && (
        <p className="text-sm text-gray-500 dark:text-gray-400">
          Loading evidence...
        </p>
      )}
      {loadError && (
        <div className="flex flex-wrap items-center gap-2">
          <p role="alert" className="text-sm text-red-600 dark:text-red-400">
            {loadError}
          </p>
          <button
            type="button"
            onClick={() => setRefreshKey((current) => current + 1)}
            className="text-sm font-semibold text-violet-700 underline dark:text-violet-300"
          >
            Retry
          </button>
        </div>
      )}
      {!loading && !loadError && evidence.length === 0 && (
        <p className="text-sm text-gray-500 dark:text-gray-400">
          No evidence has been added to this case.
        </p>
      )}

      {evidence.length > 0 && (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
          {evidence.map((item, index) => (
            <div
              key={`${item.source}-${item.id ?? index}`}
              className="min-w-0"
            >
              <button
                type="button"
                onClick={() => setSelectedEvidence(item)}
                className="group relative block w-full overflow-hidden rounded-lg border border-gray-200 bg-gray-100 text-left shadow-sm transition hover:border-violet-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-gray-700 dark:bg-gray-800"
                aria-label={`Zoom ${item.isVideo ? "video" : "image"} evidence`}
              >
                {item.isVideo ? (
                  <video
                    src={item.url}
                    muted
                    playsInline
                    preload="metadata"
                    className="h-24 w-full object-cover"
                  />
                ) : (
                  <img
                    src={item.url}
                    alt={`Supporting evidence ${index + 1}`}
                    className="h-24 w-full object-cover"
                  />
                )}
                <span className="absolute inset-0 flex items-center justify-center bg-black/0 text-xs font-semibold text-white opacity-0 transition group-hover:bg-black/25 group-hover:opacity-100 group-focus-visible:bg-black/25 group-focus-visible:opacity-100">
                  Click to zoom
                </span>
                {item.isVideo && (
                  <span className="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[10px] font-semibold text-white">
                    VIDEO
                  </span>
                )}
              </button>
              <p className="mt-1 truncate text-xs font-semibold text-gray-700 dark:text-gray-200">
                {item.source === "report"
                  ? "Initial report"
                  : additionalEvidenceLabel}
              </p>
              {item.originalName && (
                <p className="truncate text-[11px] text-gray-500 dark:text-gray-400">
                  {item.originalName}
                </p>
              )}
              <p className="truncate text-[11px] text-gray-500 dark:text-gray-400">
                {item.uploadedBy} · {formatDateTime(item.uploadedAt)}
              </p>
            </div>
          ))}
        </div>
      )}

      {selectedEvidence && (
        <div
          role="dialog"
          aria-modal="true"
          aria-label="Supporting evidence"
          className="fixed inset-0 z-[70] flex items-center justify-center bg-black/75 p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              setSelectedEvidence(null);
            }
          }}
        >
          <div className="relative max-h-[90vh] max-w-[90vw] rounded-xl bg-white p-3 dark:bg-gray-900">
            <button
              type="button"
              onClick={() => setSelectedEvidence(null)}
              className="absolute right-2 top-2 z-10 rounded-full bg-black/70 px-3 py-1 text-sm font-semibold text-white"
              aria-label="Close evidence preview"
            >
              Close
            </button>
            {selectedEvidence.isVideo ? (
              <video
                src={selectedEvidence.url}
                controls
                className="max-h-[82vh] max-w-[85vw] rounded-lg"
              />
            ) : (
              <img
                src={selectedEvidence.url}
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
