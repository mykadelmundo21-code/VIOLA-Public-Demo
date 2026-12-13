import { useEffect, useState } from "react";
import { API_BASE_URL } from "../config/api";

type ViolationEvidenceReviewProps = {
  violationId: string | number;
};

type EvidencePreview = {
  url: string;
  isVideo: boolean;
};

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

export default function ViolationEvidenceReview({
  violationId,
}: ViolationEvidenceReviewProps) {
  const [preview, setPreview] = useState<EvidencePreview | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [previewOpen, setPreviewOpen] = useState(false);
  const [retryCount, setRetryCount] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    let objectUrl: string | null = null;

    const loadEvidence = async () => {
      setLoading(true);
      setError("");
      setPreview(null);
      setPreviewOpen(false);

      const token = getAuthToken();
      if (!token) {
        setError("You are not authenticated.");
        setLoading(false);
        return;
      }

      try {
        const response = await fetch(
          `${API_BASE_URL}/violations/${encodeURIComponent(String(violationId))}/evidence`,
          {
            headers: {
              Accept: "*/*",
              Authorization: `Bearer ${token}`,
            },
            signal: controller.signal,
          },
        );

        if (!response.ok) {
          throw new Error("Unable to load supporting evidence.");
        }

        const file = await response.blob();
        objectUrl = URL.createObjectURL(file);
        setPreview({
          url: objectUrl,
          isVideo: file.type.startsWith("video/"),
        });
      } catch (caught) {
        if (caught instanceof DOMException && caught.name === "AbortError") {
          return;
        }

        setError(
          caught instanceof Error
            ? caught.message
            : "Unable to load supporting evidence.",
        );
      } finally {
        if (!controller.signal.aborted) {
          setLoading(false);
        }
      }
    };

    loadEvidence();

    return () => {
      controller.abort();
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
      }
    };
  }, [retryCount, violationId]);

  const closePreview = () => setPreviewOpen(false);

  return (
    <>
      {preview && (
        <button
          type="button"
          onClick={() => setPreviewOpen(true)}
          className="group relative block overflow-hidden rounded-lg border border-gray-200 bg-gray-100 text-left shadow-sm transition hover:border-violet-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-gray-700 dark:bg-gray-800"
          aria-label={`Zoom ${preview.isVideo ? "video" : "image"} supporting evidence`}
        >
          {preview.isVideo ? (
            <video
              src={preview.url}
              muted
              playsInline
              preload="metadata"
              className="h-20 w-28 object-cover"
            />
          ) : (
            <img
              src={preview.url}
              alt="Supporting evidence thumbnail"
              className="h-20 w-28 object-cover"
            />
          )}
          <span className="absolute inset-0 flex items-center justify-center bg-black/0 text-xs font-semibold text-white opacity-0 transition group-hover:bg-black/25 group-hover:opacity-100 group-focus-visible:bg-black/25 group-focus-visible:opacity-100">
            Click to zoom
          </span>
          {preview.isVideo && (
            <span className="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[10px] font-semibold text-white">
              VIDEO
            </span>
          )}
        </button>
      )}

      {loading && (
        <p className="text-sm text-gray-500 dark:text-gray-400">
          Loading evidence preview...
        </p>
      )}

      {error && (
        <div className="flex flex-wrap items-center gap-2">
          <p role="alert" className="text-sm text-red-600 dark:text-red-400">
            {error}
          </p>
          <button
            type="button"
            onClick={() => setRetryCount((count) => count + 1)}
            className="text-sm font-semibold text-violet-700 underline dark:text-violet-300"
          >
            Retry
          </button>
        </div>
      )}

      {previewOpen && preview && (
        <div
          role="dialog"
          aria-modal="true"
          aria-label="Supporting evidence"
          className="fixed inset-0 z-[70] flex items-center justify-center bg-black/75 p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              closePreview();
            }
          }}
        >
          <div className="relative max-h-[90vh] max-w-[90vw] rounded-xl bg-white p-3 dark:bg-gray-900">
            <button
              type="button"
              onClick={closePreview}
              className="absolute right-2 top-2 z-10 rounded-full bg-black/70 px-3 py-1 text-sm font-semibold text-white"
              aria-label="Close evidence preview"
            >
              Close
            </button>
            {preview.isVideo ? (
              <video
                src={preview.url}
                controls
                autoPlay={false}
                className="max-h-[82vh] max-w-[85vw] rounded-lg"
              />
            ) : (
              <img
                src={preview.url}
                alt="Supporting evidence"
                className="max-h-[82vh] max-w-[85vw] rounded-lg object-contain"
              />
            )}
          </div>
        </div>
      )}
    </>
  );
}
