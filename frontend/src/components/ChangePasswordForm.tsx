import { useState, type FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import { API_URL } from "../config/api";
import {
  PASSWORD_PATTERN,
  PASSWORD_VALIDATION_MESSAGE,
} from "../utils/nameValidation";

export interface ChangePasswordFormProps {
  mode?: "standalone" | "embedded";
  currentPasswordLabel?: string;
  currentPasswordPlaceholder?: string;
  submitButtonText?: string;
  loadingButtonText?: string;
  onSuccess?: (updatedUser: any) => void;
  className?: string;
}

function getToken(): string | null {
  return (
    localStorage.getItem("viola_token") ||
    sessionStorage.getItem("viola_token")
  );
}

function getStoredUser(): any | null {
  const raw =
    localStorage.getItem("viola_user") ||
    sessionStorage.getItem("viola_user");

  if (!raw) {
    return null;
  }

  try {
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

function EyeToggleIcon({ visible }: { visible: boolean }) {
  if (visible) {
    return (
      <svg
        className="h-5 w-5"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
        strokeWidth={1.5}
      >
        <path
          strokeLinecap="round"
          strokeLinejoin="round"
          d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"
        />
      </svg>
    );
  }

  return (
    <svg
      className="h-5 w-5"
      fill="none"
      viewBox="0 0 24 24"
      stroke="currentColor"
      strokeWidth={1.5}
    >
      <path
        strokeLinecap="round"
        strokeLinejoin="round"
        d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"
      />
      <path
        strokeLinecap="round"
        strokeLinejoin="round"
        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
      />
    </svg>
  );
}

export default function ChangePasswordForm({
  mode = "embedded",
  currentPasswordLabel,
  currentPasswordPlaceholder,
  submitButtonText,
  loadingButtonText,
  onSuccess,
  className,
}: ChangePasswordFormProps) {
  const navigate = useNavigate();
  const isEmbedded = mode === "embedded";

  const defaultCurrentLabel = isEmbedded
    ? "Current Password"
    : "Temporary Password";

  const defaultCurrentPlaceholder = isEmbedded
    ? "Enter your current password"
    : "Enter your temporary password";

  const defaultSubmitText = isEmbedded
    ? "Update Password"
    : "Change Password";

  const defaultLoadingText = isEmbedded
    ? "Updating..."
    : "Changing Password...";

  const resolvedCurrentLabel = currentPasswordLabel || defaultCurrentLabel;
  const resolvedCurrentPlaceholder =
    currentPasswordPlaceholder || defaultCurrentPlaceholder;
  const resolvedSubmitText = submitButtonText || defaultSubmitText;
  const resolvedLoadingText = loadingButtonText || defaultLoadingText;

  const [currentPassword, setCurrentPassword] = useState("");
  const [password, setPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");

  const [showCurrentPassword, setShowCurrentPassword] = useState(false);
  const [showNewPassword, setShowNewPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [successMessage, setSuccessMessage] = useState("");

  const clearMessages = () => {
    if (error) setError("");
    if (successMessage) setSuccessMessage("");
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    clearMessages();

    if (!PASSWORD_PATTERN.test(password)) {
      setError(PASSWORD_VALIDATION_MESSAGE);
      return;
    }

    if (password !== confirmPassword) {
      setError("New password and confirmation do not match.");
      return;
    }

    if (currentPassword === password) {
      setError("Your new password must be different from your current password.");
      return;
    }

    const token = getToken();
    const user = getStoredUser();

    if (!token) {
      setError("Your session has expired. Please log in again.");
      return;
    }

    setLoading(true);

    try {
      const response = await fetch(`${API_URL}/change-password`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify({
          current_password: currentPassword,
          password,
          password_confirmation: confirmPassword,
        }),
      });

      const data = await response.json();

      if (!response.ok) {
        if (response.status === 422 && data.errors) {
          const firstError = Object.values(data.errors)
            .flat()
            .find((message) => typeof message === "string");

          throw new Error(
            firstError || data.message || "Unable to change password."
          );
        }

        throw new Error(
          data.message || "Unable to change password. Please try again."
        );
      }

      const updatedUser = data.user || {
        ...user,
        must_change_password: false,
      };

      localStorage.removeItem("viola_token");
      localStorage.removeItem("viola_user");
      localStorage.removeItem("viola_portal");
      sessionStorage.removeItem("viola_token");
      sessionStorage.removeItem("viola_user");
      sessionStorage.removeItem("viola_portal");

      setCurrentPassword("");
      setPassword("");
      setConfirmPassword("");
      setShowCurrentPassword(false);
      setShowNewPassword(false);
      setShowConfirmPassword(false);
      setSuccessMessage("Password changed. Sign in again with your new password.");

      window.setTimeout(() => {
        if (onSuccess) {
          onSuccess(updatedUser);
        } else {
          navigate("/login", { replace: true });
        }
      }, 1200);
    } catch (err) {
      if (err instanceof TypeError) {
        setError(
          "Unable to connect to the VIOLA server. Make sure the Laravel backend is running."
        );
      } else if (err instanceof Error) {
        setError(err.message);
      } else {
        setError("Something went wrong. Please try again.");
      }
    } finally {
      setLoading(false);
    }
  };

  const inputStyle = isEmbedded
    ? "w-full rounded-lg border border-gray-300 bg-white px-4 py-3 pr-11 text-sm text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder:text-gray-400 dark:focus:border-red-500 dark:focus:ring-red-900/30"
    : "w-full rounded-lg border border-gray-300 bg-white px-4 py-3 pr-11 text-sm text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white dark:placeholder:text-gray-500 dark:focus:border-red-500 dark:focus:ring-red-900/30 dark:disabled:bg-gray-900";

  return (
    <form
      onSubmit={handleSubmit}
      className={
        className ||
        (isEmbedded ? "space-y-6 p-6" : "space-y-5")
      }
    >
      {error && (
        <div
          role="alert"
          className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-300"
        >
          {error}
        </div>
      )}

      {!isEmbedded && successMessage && (
        <div
          role="status"
          className="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 dark:border-green-900/50 dark:bg-green-950/40 dark:text-green-300"
        >
          {successMessage}
        </div>
      )}

      {/* Current Password Field */}
      <div>
        <label
          htmlFor="current-password"
          className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
        >
          {resolvedCurrentLabel}
        </label>

        <div className="relative">
          <input
            id="current-password"
            type={showCurrentPassword ? "text" : "password"}
            value={currentPassword}
            onChange={(e) => {
              setCurrentPassword(e.target.value);
              clearMessages();
            }}
            placeholder={resolvedCurrentPlaceholder}
            autoComplete="current-password"
            disabled={loading}
            required
            className={inputStyle}
          />
          <button
            type="button"
            onClick={() => setShowCurrentPassword(!showCurrentPassword)}
            aria-label={showCurrentPassword ? "Hide password" : "Show password"}
            className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:text-gray-400 dark:hover:text-gray-200 focus:outline-none"
          >
            <EyeToggleIcon visible={showCurrentPassword} />
          </button>
        </div>
      </div>

      {/* New Password Field */}
      <div>
        <label
          htmlFor="new-password"
          className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
        >
          New Password
        </label>

        <div className="relative">
          <input
            id="new-password"
            type={showNewPassword ? "text" : "password"}
            value={password}
            onChange={(e) => {
              setPassword(e.target.value);
              clearMessages();
            }}
            placeholder="Enter a strong new password"
            autoComplete="new-password"
            disabled={loading}
            required
            minLength={8}
            pattern={PASSWORD_PATTERN.source}
            title={PASSWORD_VALIDATION_MESSAGE}
            className={inputStyle}
          />
          <button
            type="button"
            onClick={() => setShowNewPassword(!showNewPassword)}
            aria-label={showNewPassword ? "Hide password" : "Show password"}
            className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:text-gray-400 dark:hover:text-gray-200 focus:outline-none"
          >
            <EyeToggleIcon visible={showNewPassword} />
          </button>
        </div>
        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
          {PASSWORD_VALIDATION_MESSAGE} It must also be different from your current password.
        </p>
      </div>

      {/* Confirm Password Field */}
      <div>
        <label
          htmlFor="confirm-password"
          className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
        >
          Confirm New Password
        </label>

        <div className="relative">
          <input
            id="confirm-password"
            type={showConfirmPassword ? "text" : "password"}
            value={confirmPassword}
            onChange={(e) => {
              setConfirmPassword(e.target.value);
              clearMessages();
            }}
            placeholder="Confirm your new password"
            autoComplete="new-password"
            disabled={loading}
            required
            minLength={8}
            pattern={PASSWORD_PATTERN.source}
            title={PASSWORD_VALIDATION_MESSAGE}
            className={inputStyle}
          />
          <button
            type="button"
            onClick={() => setShowConfirmPassword(!showConfirmPassword)}
            aria-label={showConfirmPassword ? "Hide password" : "Show password"}
            className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:text-gray-400 dark:hover:text-gray-200 focus:outline-none"
          >
            <EyeToggleIcon visible={showConfirmPassword} />
          </button>
        </div>
      </div>

      {/* Submit Button & Action Bar */}
      {isEmbedded ? (
        <div className="flex flex-col gap-3 border-t border-gray-200 pt-6 sm:flex-row sm:items-center sm:justify-end dark:border-gray-700">
          {successMessage && (
            <p className="text-sm font-medium text-green-600 dark:text-green-400">
              {successMessage}
            </p>
          )}

          <button
            type="submit"
            disabled={loading}
            className="rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-60"
          >
            {loading ? (
              <span className="flex items-center gap-2">
                <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/30 border-t-white" />
                {resolvedLoadingText}
              </span>
            ) : (
              resolvedSubmitText
            )}
          </button>
        </div>
      ) : (
        <button
          type="submit"
          disabled={loading}
          className="flex w-full items-center justify-center rounded-lg bg-red-700 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-200 active:bg-red-900 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {loading ? (
            <>
              <span className="mr-2 h-4 w-4 animate-spin rounded-full border-2 border-white/30 border-t-white" />
              {resolvedLoadingText}
            </>
          ) : (
            resolvedSubmitText
          )}
        </button>
      )}
    </form>
  );
}
