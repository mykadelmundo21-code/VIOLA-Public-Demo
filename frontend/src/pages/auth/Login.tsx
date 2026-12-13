import { useState, type FormEvent } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useTenantBranding } from "../../context/TenantContext";
import BrandIdentity from "../../components/BrandIdentity";

type LoginResponse = {
  message?: string;
  user?: {
    id: number;
    name: string;
    email: string;
    role: string;
    phone?: string | null;
    profile_photo?: string | null;
    must_change_password?: boolean;
  };
  token?: string;
};

import { API_URL } from "../../config/api";

export default function Login() {
  const branding = useTenantBranding();
  const navigate = useNavigate();

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);

  const [remember, setRemember] = useState(false);

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  const handleSubmit = async (
    event: FormEvent<HTMLFormElement>,
  ) => {
    event.preventDefault();

    setError("");
    setSuccess("");
    setLoading(true);

    try {
      const response = await fetch(`${API_URL}/login`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          email: email.trim(),
          password,
          remember,
        }),
      });

      const data: LoginResponse =
        await response.json();

      if (!response.ok) {
        if (response.status === 422) {
          throw new Error(
            data.message ||
              "The email or password you entered is incorrect.",
          );
        }

        throw new Error(
          data.message ||
            "Unable to sign in. Please try again.",
        );
      }

      if (!data.token || !data.user) {
        throw new Error(
          "Invalid response received from the server.",
        );
      }

      const role =
        data.user.role.toLowerCase();

      if (
        role !== "guidance" &&
        role !== "guidance_assistant" &&
        role !== "teacher" &&
        role !== "parent"
      ) {
        throw new Error(
          "Your account does not have a valid VIOLA role.",
        );
      }

      localStorage.removeItem("viola_token");
      localStorage.removeItem("viola_user");
      localStorage.removeItem("viola_portal");

      sessionStorage.removeItem("viola_token");
      sessionStorage.removeItem("viola_user");
      sessionStorage.removeItem("viola_portal");

      const storage = remember
        ? localStorage
        : sessionStorage;

      storage.setItem(
        "viola_token",
        data.token,
      );

      storage.setItem(
        "viola_user",
        JSON.stringify(data.user),
      );

      storage.setItem(
        "viola_portal",
        role,
      );

      window.dispatchEvent(
        new CustomEvent(
          "viola-auth-changed",
          {
            detail: data.user,
          },
        ),
      );

      window.dispatchEvent(
        new CustomEvent(
          "viola-profile-updated",
          {
            detail: data.user,
          },
        ),
      );

      window.dispatchEvent(
        new CustomEvent(
          "viola-preferences-loaded",
          {
            detail: data.user,
          },
        ),
      );

      if (data.user.must_change_password) {
        setSuccess(
          "Login successful. You need to change your temporary password.",
        );

        navigate("/change-password", {
          replace: true,
        });

        return;
      }

      setSuccess(
        "Login successful. Redirecting...",
      );

      switch (role) {
        case "guidance":
        case "guidance_assistant":
          navigate("/guidance", {
            replace: true,
          });
          break;

        case "teacher":
          navigate("/teacher", {
            replace: true,
          });
          break;

        case "parent":
          navigate("/parent", {
            replace: true,
          });
          break;
      }
    } catch (err) {
      if (err instanceof TypeError) {
        setError(
          "Unable to connect to the VIOLA server. Make sure the Laravel backend is running.",
        );
      } else if (err instanceof Error) {
        setError(err.message);
      } else {
        setError(
          "Something went wrong. Please try again.",
        );
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="viola-app relative flex min-h-screen items-center justify-center overflow-hidden bg-[#f5f3ff] px-3 py-5 sm:px-6 sm:py-10 dark:bg-gray-950">
      <div aria-hidden="true" className="pointer-events-none absolute -left-28 -top-32 h-96 w-96 rounded-full bg-violet-300/40 blur-3xl dark:bg-violet-700/20" />
      <div aria-hidden="true" className="pointer-events-none absolute -bottom-40 -right-24 h-[28rem] w-[28rem] rounded-full bg-fuchsia-200/50 blur-3xl dark:bg-indigo-700/20" />
      <div className="relative w-full max-w-6xl overflow-hidden rounded-[1.75rem] border border-white/70 bg-white shadow-[0_28px_100px_rgba(48,32,105,0.16)] dark:border-gray-800 dark:bg-gray-900">
        <div className="grid min-h-[min(720px,calc(100dvh-2.5rem))] md:grid-cols-[0.92fr_1.08fr]">

          <div className="relative flex flex-col justify-center overflow-hidden bg-gradient-to-br from-[#20134d] via-[#4c1d95] to-[#6d28d9] px-7 py-8 text-white sm:px-10 md:p-12">
            <div
              aria-hidden="true"
              className="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#20134d]/75 via-[#4c1d95]/85 to-[#6d28d9]/95 dark:from-[#17103a]/80 dark:via-[#2e1665]/90 dark:to-[#4c1d95]/95"
            />
            <div aria-hidden="true" className="pointer-events-none absolute -right-20 -top-24 h-72 w-72 rounded-full border border-white/10 bg-white/5" />
            <div aria-hidden="true" className="pointer-events-none absolute -bottom-32 -left-24 h-72 w-72 rounded-full border border-white/10 bg-violet-400/10" />

            <BrandIdentity
              showName={false}
              showBrandName={false}
              className="relative z-10 mb-6 text-white [&_img]:h-14 [&_img]:w-14 sm:mb-12 sm:[&_img]:h-16 sm:[&_img]:w-16"
            />

            <h1 className="relative z-10 text-4xl font-bold tracking-tight sm:text-5xl">
              VIOLA
            </h1>

            <p className="relative z-10 mt-2 text-xs font-semibold uppercase tracking-[0.14em] text-violet-200 sm:text-sm">
              {branding.name.replace(" Guidance Portal", "")}
            </p>

            <p className="relative z-10 mt-3 text-base font-medium leading-relaxed text-violet-100 sm:text-lg">
              An Intelligent Student
              <br />
              Violation Monitoring System
            </p>

            <div className="relative z-10 mt-7 hidden border-t border-white/20 pt-6 md:mt-10 md:block">
              <p className="max-w-sm text-sm leading-relaxed text-violet-100/80">
                A centralized platform for violation reporting,
                student monitoring, assessment, and intervention.
              </p>
            </div>

            <div className="relative z-10 mt-8 h-1 w-16 rounded-full bg-fuchsia-300" />
          </div>

          <div className="flex items-center px-6 py-8 sm:p-10 md:p-12">
            <div className="mx-auto w-full max-w-md">

              <div className="mb-8">
                <p className="text-sm font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">
                  Welcome Back
                </p>

                <h2 className="mt-2 text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                  Sign in to VIOLA
                </h2>

                <p className="mt-2 text-sm leading-relaxed text-gray-500 dark:text-gray-400">
                  Enter your account credentials to continue.
                </p>
              </div>

              {error && (
                <div
                  role="alert"
                  className="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-300"
                >
                  {error}
                </div>
              )}

              {success && (
                <div
                  role="status"
                  className="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 dark:border-green-900/50 dark:bg-green-950/40 dark:text-green-300"
                >
                  {success}
                </div>
              )}

              <form
                onSubmit={handleSubmit}
                className="space-y-5"
              >

                <div>
                  <label
                    htmlFor="email"
                    className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
                  >
                    Email Address
                  </label>

                  <input
                    id="email"
                    name="email"
                    type="email"
                    value={email}
                    onChange={(event) =>
                      setEmail(event.target.value)
                    }
                    placeholder="Enter your email"
                    autoComplete="email"
                    disabled={loading}
                    className="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-violet-600 focus:ring-2 focus:ring-violet-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white dark:placeholder:text-gray-500 dark:focus:border-violet-500 dark:focus:ring-violet-900/30 dark:disabled:bg-gray-900"
                    required
                  />
                </div>

                <div>
                  <div className="mb-2 flex items-center justify-between">
                    <label
                      htmlFor="password"
                      className="block text-sm font-semibold text-gray-700 dark:text-gray-200"
                    >
                      Password
                    </label>

                    <Link
                      to="/forgot-password"
                      className="text-sm font-medium text-violet-700 transition hover:text-violet-900 dark:text-violet-300 dark:hover:text-violet-200"
                    >
                      Forgot password?
                    </Link>
                  </div>

                  <div className="relative">
                    <input
                      id="password"
                      name="password"
                      type={showPassword ? "text" : "password"}
                      value={password}
                      onChange={(event) =>
                        setPassword(event.target.value)
                      }
                      placeholder="Enter your password"
                      autoComplete="current-password"
                      disabled={loading}
                      className="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-11 text-sm text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-violet-600 focus:ring-2 focus:ring-violet-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white dark:placeholder:text-gray-500 dark:focus:border-violet-500 dark:focus:ring-violet-900/30 dark:disabled:bg-gray-900"
                      required
                    />
                    <button
                      type="button"
                      onClick={() => setShowPassword(!showPassword)}
                      aria-label={showPassword ? "Hide password" : "Show password"}
                      className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300 focus:outline-none"
                    >
                      {showPassword ? (
                        <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={1.5}>
                          <path strokeLinecap="round" strokeLinejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                      ) : (
                        <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={1.5}>
                          <path strokeLinecap="round" strokeLinejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                          <path strokeLinecap="round" strokeLinejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                      )}
                    </button>
                  </div>
                </div>

                <div className="flex items-center">
                  <input
                    id="remember"
                    name="remember"
                    type="checkbox"
                    checked={remember}
                    onChange={(event) =>
                      setRemember(event.target.checked)
                    }
                    disabled={loading}
                    className="h-4 w-4 rounded border-gray-300 text-violet-700 accent-violet-700 focus:ring-violet-600"
                  />

                  <label
                    htmlFor="remember"
                    className="ml-2 text-sm text-gray-600 dark:text-gray-400"
                  >
                    Remember me
                  </label>
                </div>

                <button
                  type="submit"
                  disabled={loading}
                  className="flex w-full items-center justify-center rounded-xl bg-violet-700 py-3 text-sm font-semibold text-white shadow-lg shadow-violet-700/20 transition hover:bg-violet-800 focus:outline-none focus:ring-2 focus:ring-violet-200 active:bg-violet-900 disabled:cursor-not-allowed disabled:opacity-60"
                >
                  {loading ? (
                    <>
                      <span className="mr-2 h-4 w-4 animate-spin rounded-full border-2 border-white/30 border-t-white" />
                      Signing In...
                    </>
                  ) : (
                    "Sign In"
                  )}
                </button>
              </form>

              <div className="mt-8 border-t border-gray-200 pt-6 dark:border-gray-800">
                <p className="text-center text-xs text-gray-400">
                  VIOLA • An Intelligent Student Violation Monitoring
                </p>
              </div>

            </div>
          </div>

        </div>
      </div>
    </div>
  );
}