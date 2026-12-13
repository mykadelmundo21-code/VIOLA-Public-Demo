import {
  useEffect,
  useState,
} from "react";
import {
  useLocation,
  useNavigate,
} from "react-router-dom";
import NotificationBell from "./NotificationBell";
import BrandIdentity from "./BrandIdentity";

type UserProfile = {
  id: number | string;
  name: string;
  email: string;
  contact: string;
  role: string;
  photo: string | null;
};

type ProfileUpdate = Partial<UserProfile> & {
  phone?: string | null;
  profile_photo?: string | null;
};

import { API_BASE_URL } from "../config/api";

function getAuthToken(): string | null {
  return (
    localStorage.getItem(
      "viola_token",
    ) ||
    sessionStorage.getItem(
      "viola_token",
    )
  );
}

function normalizePhotoUrl(
  photo: string | null,
): string | null {
  if (!photo) {
    return null;
  }

  if (
    photo.startsWith("http://") ||
    photo.startsWith("https://")
  ) {
    return photo;
  }

  const backendUrl =
    API_BASE_URL.replace(
      /\/api\/?$/,
      "",
    );

  if (photo.startsWith("/")) {
    return `${backendUrl}${photo}`;
  }

  if (photo.startsWith("storage/")) {
    return `${backendUrl}/${photo}`;
  }

  return `${backendUrl}/storage/${photo}`;
}

function getRoleName(
  role: string,
): string {
  switch (role.toLowerCase()) {
    case "guidance":
      return "Administrator";

    case "guidance_assistant":
      return "Guidance Assistant";

    case "teacher":
      return "Faculty";

    case "parent":
      return "Guardian";

    default:
      return role;
  }
}

export default function Topbar() {
  const location =
    useLocation();
  const navigate =
    useNavigate();

  const path =
    location.pathname;

  const [
    profile,
    setProfile,
  ] =
    useState<UserProfile | null>(
      null,
    );

  const isGuidance =
    path.startsWith(
      "/guidance",
    );

  const isTeacher =
    path.startsWith(
      "/teacher",
    );

  const isParent =
    path.startsWith(
      "/parent",
    );

  useEffect(() => {
    const fetchProfile =
      async () => {
        const token =
          getAuthToken();

        if (!token) {
          return;
        }

        try {
          const response =
            await fetch(
              `${API_BASE_URL}/settings/profile`,
              {
                method: "GET",
                headers: {
                  Accept:
                    "application/json",
                  Authorization: `Bearer ${token}`,
                },
              },
            );

          if (!response.ok) {
            return;
          }

          const data =
            await response.json();

          if (!data.user) {
            return;
          }

          setProfile({
            id: data.user.id,
            name: data.user.name,
            email: data.user.email,
            contact:
              data.user.contact ||
              "",
            role: data.user.role,
            photo:
              normalizePhotoUrl(
                data.user.photo,
              ),
          });
        } catch {
          return;
        }
      };

    fetchProfile();
  }, []);

  useEffect(() => {
    const handleProfileUpdate =
      (event: Event) => {
        const customEvent =
          event as CustomEvent<ProfileUpdate>;

        if (!customEvent.detail) {
          return;
        }

        const updatedProfile = customEvent.detail;
        const photo =
          updatedProfile.photo !== undefined
            ? updatedProfile.photo
            : updatedProfile.profile_photo;

        setProfile((current) => ({
          id: updatedProfile.id ?? current?.id ?? "",
          name: updatedProfile.name ?? current?.name ?? "",
          email: updatedProfile.email ?? current?.email ?? "",
          contact:
            updatedProfile.contact ??
            updatedProfile.phone ??
            current?.contact ??
            "",
          role: updatedProfile.role ?? current?.role ?? "",
          photo:
            photo === undefined
              ? current?.photo ?? null
              : normalizePhotoUrl(photo),
        }));
      };

    window.addEventListener(
      "viola-profile-updated",
      handleProfileUpdate,
    );

    return () => {
      window.removeEventListener(
        "viola-profile-updated",
        handleProfileUpdate,
      );
    };
  }, []);

  let portal = "";
  let fallbackName = "";
  let fallbackRole = "";
  let fallbackInitials = "";

  if (isGuidance) {
    portal =
      "Guidance Portal";

    fallbackName =
      "Guidance";

    fallbackRole =
      "Administrator";

    fallbackInitials =
      "G";
  } else if (isTeacher) {
    portal =
      "Teacher Portal";

    fallbackName =
      "Teacher";

    fallbackRole =
      "Faculty";

    fallbackInitials =
      "T";
  } else if (isParent) {
    portal =
      "Parent Portal";

    fallbackName =
      "Parent";

    fallbackRole =
      "Guardian";

    fallbackInitials =
      "P";
  } else {
    portal =
      "VIOLA Portal";

    fallbackName =
      "VIOLA User";

    fallbackRole = "";

    fallbackInitials =
      "V";
  }

  const userName =
    profile?.name ||
    fallbackName;

  const role =
    profile?.role
      ? getRoleName(
          profile.role,
        )
      : fallbackRole;

  const initials =
    profile?.name
      ?.trim()
      .split(/\s+/)
      .map(
        (part) =>
          part.charAt(0),
      )
      .slice(0, 2)
      .join("")
      .toUpperCase() ||
    fallbackInitials;

  return (
    <header className="sticky top-0 z-30 isolate flex min-h-[4.5rem] w-full items-center justify-between border-b border-violet-100/80 bg-white/20 px-3 backdrop-blur-xl dark:border-gray-800 dark:bg-gray-900/20 sm:min-h-20 sm:px-5 md:px-8">
      <div
        aria-hidden="true"
        className="absolute inset-0 bg-gradient-to-r from-white/0 via-white/35 to-white/85 dark:from-gray-900/0 dark:via-gray-900/35 dark:to-gray-900/85 sm:from-white/15 sm:via-white/75 sm:to-white dark:sm:from-gray-900/15 dark:sm:via-gray-900/75 dark:sm:to-gray-900"
      />

      <div className="relative z-10 flex min-w-0 flex-1 items-center">
        <BrandIdentity
          compact
          className="text-gray-950 dark:text-white [&_span]:font-black [&>div:nth-child(2)]:mt-1 [&>div:nth-child(2)]:rounded-md [&>div:nth-child(2)]:border [&>div:nth-child(2)]:border-white/80 [&>div:nth-child(2)]:bg-white/75 [&>div:nth-child(2)]:px-1.5 [&>div:nth-child(2)]:py-1 [&>div:nth-child(2)]:shadow-sm [&>div:nth-child(2)]:backdrop-blur-sm dark:[&>div:nth-child(2)]:border-gray-600/80 dark:[&>div:nth-child(2)]:bg-gray-900/80 sm:hidden"
        />

        <div className="hidden min-w-0 sm:block">
          <p className="hidden truncate rounded-full border border-white/60 bg-white/70 px-3 py-1.5 text-[10px] font-semibold uppercase tracking-[0.16em] text-violet-700 shadow-sm backdrop-blur-sm sm:block sm:text-xs dark:border-gray-700/60 dark:bg-gray-900/70 dark:text-violet-300">
            {portal}
          </p>
        </div>
      </div>

      <div className="relative z-10 ml-2 flex shrink-0 items-center gap-1.5 sm:ml-3 sm:gap-4">

        <NotificationBell />

        <div className="hidden h-8 w-px bg-gray-200 sm:block dark:bg-gray-700" />

        <button
          type="button"
          aria-label={`Open settings for ${userName}`}
          onClick={() => navigate("/settings")}
          className="flex items-center gap-2 rounded-lg text-left transition-opacity hover:opacity-80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2 sm:gap-3"
        >

          {profile?.photo ? (
            <img
              src={profile.photo}
              alt={userName}
              className="h-9 w-9 shrink-0 rounded-full object-cover ring-2 ring-gray-100 sm:h-10 sm:w-10 dark:ring-gray-700"
              onError={() => {
                setProfile(
                  (current) =>
                    current
                      ? {
                          ...current,
                          photo: null,
                        }
                      : current,
                );
              }}
            />
          ) : (
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-800 text-sm font-bold text-white sm:h-10 sm:w-10 dark:bg-gray-200 dark:text-gray-900">
              {initials}
            </div>
          )}

          <div className="hidden min-w-0 sm:block">

            <p className="max-w-[160px] truncate text-sm font-semibold text-gray-900 dark:text-white">
              {userName}
            </p>

            <p className="text-xs text-gray-500 dark:text-gray-400">
              {role}
            </p>

          </div>
        </button>
      </div>
    </header>
  );
}