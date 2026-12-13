import { useEffect } from "react";
import { useNavigate } from "react-router-dom";
import ChangePasswordForm from "../../components/ChangePasswordForm";
import BrandIdentity from "../../components/BrandIdentity";

type StoredUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  must_change_password?: boolean;
  [key: string]: any;
};

function getToken(): string | null {
  return (
    localStorage.getItem("viola_token") ||
    sessionStorage.getItem("viola_token")
  );
}

function getStoredUser(): StoredUser | null {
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

export default function ChangePassword() {
  const navigate = useNavigate();

  const user = getStoredUser();
  const token = getToken();

  useEffect(() => {
    if (!token || !user) {
      navigate("/login", {
        replace: true,
      });
    }
  }, [token, user, navigate]);

  if (!token || !user) {
    return null;
  }

  return (
    <div className="viola-app relative flex min-h-screen items-center justify-center overflow-hidden bg-[#f5f3ff] px-3 py-5 sm:px-6 sm:py-10 dark:bg-gray-950">
      <div aria-hidden="true" className="pointer-events-none absolute -right-24 -top-28 h-80 w-80 rounded-full bg-violet-300/40 blur-3xl dark:bg-violet-700/20" />
      <div className="relative w-full max-w-md rounded-[1.75rem] border border-white/70 bg-white p-6 shadow-[0_28px_100px_rgba(48,32,105,0.16)] sm:p-8 md:p-10 dark:border-gray-800 dark:bg-gray-900">
        <div className="mb-8">
          <BrandIdentity className="mb-6 text-gray-900 dark:text-white" />

          <p className="text-sm font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">
            First Login
          </p>

          <h1 className="mt-2 text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
            Change Your Password
          </h1>

          <p className="mt-3 text-sm leading-relaxed text-gray-500 dark:text-gray-400">
            For security, you need to change your temporary password before continuing to VIOLA.
          </p>
        </div>

        <ChangePasswordForm
          mode="standalone"
          currentPasswordLabel="Temporary Password"
          currentPasswordPlaceholder="Enter your temporary password"
          submitButtonText="Change Password"
          loadingButtonText="Changing Password..."
          onSuccess={() => {
            navigate("/login", {
              replace: true,
            });
          }}
        />
      </div>
    </div>
  );
}