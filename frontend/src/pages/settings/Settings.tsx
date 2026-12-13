import { useEffect, useState } from "react";
import type {
  ChangeEvent,
  FormEvent,
} from "react";

type UserProfile = {
  id: number;
  name: string;
  email: string;
  contact: string;
  role: string;
  photo: string | null;
  dark_mode: boolean;
  notifications_enabled: boolean;
  case_updates: boolean;
  system_notifications: boolean;
};

/**
 * ============================================================================
 * THESIS / CAPSTONE CREDITS CONFIGURATION (PLACEHOLDER SLOTS)
 * ----------------------------------------------------------------------------
 * Replace the placeholder values below with your thesis team's actual details,
 * institutional affiliation, adviser information, and research project data.
 * ============================================================================
 */
interface ThesisTeamMember {
  name: string;
  role: string;
  institution: string;
  email: string;
  contribution: string;
}

interface ThesisCreditsConfig {
  projectTitle: string;
  subtitle: string;
  institutionName: string;
  departmentOrCollege: string;
  degreeProgram: string;
  academicYear: string;
  adviser: {
    name: string;
    role: string;
  };
  teamMembers: ThesisTeamMember[];
  acknowledgment: string;
}

const THESIS_CREDITS: ThesisCreditsConfig = {
  projectTitle: "VIOLA: Intelligent Student Violation Monitoring & Guidance Management System",
  subtitle: "Undergraduate Thesis / Capstone Research Project",
  institutionName: "Philippine Christian University - Dasmariñas",
  departmentOrCollege: "College of Informatics",
  degreeProgram: "Bachelor of Science in Information Technology",
  academicYear: "A.Y. 2025 – 2026",
  adviser: {
    name: "Jose Q. Velasquez",
    role: "Thesis Adviser / Faculty Mentor",
  },
  teamMembers: [
    {
      name: "Myka B. Del Mundo",
      role: "Project Lead & Full-Stack Developer",
      institution: "College of Informatics",
      email: "mbdelmundo@pcu.edu.ph",
      contribution: "System architecture, full-stack implementation, and API services integration",
    },
    {
      name: "Stephen P. Lim",
      role: "Database & Feature Implementation Developer",
      institution: "College of Informatics",
      email: "splim@pcu.edu.ph",
      contribution: "Database migrations, feature implementation, system refinements",
    },
    {
      name: "Nina Franchesca J. Libarnes",
      role: "Thesis & System Documentation Writer",
      institution: "College of Informatics",
      email: "nfjlibarnes@pcu.edu.ph",
      contribution: "Research documentation",
    },
    {
      name: "Izie Chloe C. Gatchalian",
      role: "Thesis Writer & Document Manager",
      institution: "College of Informatics",
      email: "iccgatchalian@pcu.edu.ph",
      contribution: "Managing required documents, research documentation",
    },
  ],
  acknowledgment:
    "This system was developed as part of an undergraduate thesis/capstone research study. Special thanks to our thesis adviser, the guidance department, and faculty evaluators for their invaluable guidance and support.",
};

import { API_BASE_URL, BACKEND_URL } from "../../config/api";
import ChangePasswordForm from "../../components/ChangePasswordForm";
import {
  ACCOUNT_NAME_MAX_LENGTH,
  ACCOUNT_NAME_PATTERN,
  ACCOUNT_NAME_VALIDATION_MESSAGE,
  CONTACT_NUMBER_PATTERN,
  CONTACT_NUMBER_VALIDATION_MESSAGE,
} from "../../utils/nameValidation";

function getAuthToken(): string | null {
  return (
    localStorage.getItem("viola_token") ||
    sessionStorage.getItem("viola_token")
  );
}

function getRoleName(role: string): string {
  switch (role) {
    case "guidance":
      return "Guidance Administrator";

    case "teacher":
      return "Teacher / Faculty";

    case "parent":
      return "Parent / Guardian";

    default:
      return role;
  }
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

  const backendUrl = BACKEND_URL;

  if (photo.startsWith("/")) {
    return `${backendUrl}${photo}`;
  }

  if (photo.startsWith("storage/")) {
    return `${backendUrl}/${photo}`;
  }

  return `${backendUrl}/storage/${photo}`;
}

function notifyProfileUpdated(
  profile: UserProfile,
) {
  window.dispatchEvent(
    new CustomEvent(
      "viola-profile-updated",
      {
        detail: profile,
      },
    ),
  );
}

async function uploadProfilePhoto(
  file: File,
  token: string,
): Promise<UserProfile> {
  const formData = new FormData();
  formData.append("photo", file);

  const response = await fetch(
    `${API_BASE_URL}/settings/profile/photo`,
    {
      method: "POST",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      body: formData,
    },
  );

  const data = await response.json();

  if (!response.ok) {
    throw new Error(
      data.message ||
        "Unable to upload profile picture.",
    );
  }

  const user = data.user;

  return {
    id: user.id,
    name: user.name,
    email: user.email,
    contact: user.contact || "",
    role: user.role,
    photo: normalizePhotoUrl(user.photo),
    dark_mode: Boolean(user.dark_mode),
    notifications_enabled: Boolean(user.notifications_enabled),
    case_updates: Boolean(user.case_updates),
    system_notifications: Boolean(user.system_notifications),
  };
}

export default function Settings() {
  const [profile, setProfile] =
    useState<UserProfile | null>(null);

  const [hasSavedContact, setHasSavedContact] =
    useState(false);

  const [loading, setLoading] =
    useState(true);

  const [saving, setSaving] =
    useState(false);

  const [uploadingPhoto, setUploadingPhoto] =
    useState(false);

  const [pendingPhoto, setPendingPhoto] =
    useState<File | null>(null);

  const [previewPhotoUrl, setPreviewPhotoUrl] =
    useState<string | null>(null);

  const [savingPreferences, setSavingPreferences] =
    useState(false);

  const [saved, setSaved] =
    useState(false);

  const [error, setError] =
    useState("");

  const [darkMode, setDarkMode] =
    useState(false);

  const [
    notificationsEnabled,
    setNotificationsEnabled,
  ] = useState(true);

  const [caseUpdates, setCaseUpdates] =
    useState(true);

  const [
    systemNotifications,
    setSystemNotifications,
  ] = useState(true);

  const [creditsExpanded, setCreditsExpanded] =
    useState(false);

  const [isMobileViewport, setIsMobileViewport] =
    useState(() => !window.matchMedia("(min-width: 768px)").matches);

  useEffect(() => {
    const mediaQuery = window.matchMedia("(min-width: 768px)");
    const updateViewport = () => {
      setIsMobileViewport(!mediaQuery.matches);

      if (mediaQuery.matches) {
        setCreditsExpanded(false);
      }
    };

    updateViewport();
    mediaQuery.addEventListener("change", updateViewport);

    return () => {
      mediaQuery.removeEventListener("change", updateViewport);
    };
  }, []);

  useEffect(
    () => () => {
      if (previewPhotoUrl) {
        URL.revokeObjectURL(previewPhotoUrl);
      }
    },
    [previewPhotoUrl],
  );

  useEffect(() => {
    const fetchProfile = async () => {
      const token = getAuthToken();

      if (!token) {
        setError(
          "No authentication token found. Please log in again.",
        );
        setLoading(false);
        return;
      }

      try {
        const response = await fetch(
          `${API_BASE_URL}/settings/profile`,
          {
            method: "GET",
            headers: {
              Accept: "application/json",
              Authorization: `Bearer ${token}`,
            },
          },
        );

        const data =
          await response.json();

        if (!response.ok) {
          throw new Error(
            data.message ||
              "Unable to load profile.",
          );
        }

        const user =
          data.user;

        const loadedProfile: UserProfile = {
          id: user.id,
          name: user.name,
          email: user.email,
          contact:
            user.contact || "",
          role: user.role,
          photo:
            normalizePhotoUrl(
              user.photo,
            ),
          dark_mode:
            Boolean(user.dark_mode),
          notifications_enabled:
            Boolean(
              user.notifications_enabled,
            ),
          case_updates:
            Boolean(user.case_updates),
          system_notifications:
            Boolean(
              user.system_notifications,
            ),
        };

        setProfile(
          loadedProfile,
        );
        setHasSavedContact(Boolean(loadedProfile.contact.trim()));

        setDarkMode(
          loadedProfile.dark_mode,
        );

        setNotificationsEnabled(
          loadedProfile.notifications_enabled,
        );

        setCaseUpdates(
          loadedProfile.case_updates,
        );

        setSystemNotifications(
          loadedProfile.system_notifications,
        );
      } catch (err) {
        setError(
          err instanceof Error
            ? err.message
            : "Unable to load profile.",
        );
      } finally {
        setLoading(false);
      }
    };

    fetchProfile();
  }, []);

  useEffect(() => {
    if (loading) {
      return;
    }

    if (darkMode) {
      document.documentElement.classList.add(
        "dark",
      );
    } else {
      document.documentElement.classList.remove(
        "dark",
      );
    }
  }, [darkMode, loading]);

  const handleProfileChange = (
    event: ChangeEvent<HTMLInputElement>,
  ) => {
    if (!profile) {
      return;
    }

    const {
      name,
      value,
    } = event.target;

    setProfile((current) =>
      current
        ? {
            ...current,
            [name]: value,
          }
        : current,
    );

    setSaved(false);
    setError("");
  };

  const handlePhotoChange = (
    event: ChangeEvent<HTMLInputElement>,
  ) => {
    const file = event.target.files?.[0];

    if (!file) {
      return;
    }

    if (!file.type.startsWith("image/")) {
      setError("Please select a valid image file.");
      event.target.value = "";
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      setError("Profile picture must not exceed 5MB.");
      event.target.value = "";
      return;
    }

    setPendingPhoto(file);
    setPreviewPhotoUrl(URL.createObjectURL(file));
    setSaved(false);
    setError("");
    event.target.value = "";
  };

  const handleSubmit = async (
    event: FormEvent<HTMLFormElement>,
  ) => {
    event.preventDefault();

    if (!profile) {
      return;
    }

    const trimmedName = profile.name.trim();

    if (
      trimmedName.length > ACCOUNT_NAME_MAX_LENGTH ||
      !ACCOUNT_NAME_PATTERN.test(trimmedName)
    ) {
      setError(ACCOUNT_NAME_VALIDATION_MESSAGE);
      return;
    }

    const trimmedContact = profile.contact.trim();

    if (hasSavedContact && !trimmedContact) {
      setError(
        "Contact number is required because one is already saved. Enter a valid 11-digit number.",
      );
      return;
    }

    if (
      trimmedContact &&
      !CONTACT_NUMBER_PATTERN.test(trimmedContact)
    ) {
      setError(CONTACT_NUMBER_VALIDATION_MESSAGE);
      return;
    }

    const token = getAuthToken();

    if (!token) {
      setError(
        "Your session has expired. Please log in again.",
      );
      return;
    }

    setSaving(true);
    setSaved(false);
    setError("");

    let profileSavedBeforePhotoUpload: UserProfile | null = null;

    try {
      const response = await fetch(
        `${API_BASE_URL}/settings/profile`,
        {
          method: "PUT",
          headers: {
            Accept: "application/json",
            "Content-Type":
              "application/json",
            Authorization: `Bearer ${token}`,
          },
          body: JSON.stringify({
            name: trimmedName,
            email: profile.email,
            contact: trimmedContact,
          }),
        },
      );

      const data =
        await response.json();

      if (!response.ok) {
        throw new Error(
          data.message ||
            "Unable to save profile.",
        );
      }

      const updatedUser =
        data.user;

      const profileFromSave: UserProfile = {
        id: updatedUser.id,
        name: updatedUser.name,
        email: updatedUser.email,
        contact:
          updatedUser.contact || "",
        role: updatedUser.role,
        photo:
          normalizePhotoUrl(
            updatedUser.photo,
          ),
        dark_mode:
          Boolean(
            updatedUser.dark_mode,
          ),
        notifications_enabled:
          Boolean(
            updatedUser.notifications_enabled,
          ),
        case_updates:
          Boolean(
            updatedUser.case_updates,
          ),
        system_notifications:
          Boolean(
            updatedUser.system_notifications,
          ),
      };

      profileSavedBeforePhotoUpload =
        profileFromSave;

      let updatedProfile = profileFromSave;

      if (pendingPhoto) {
        setUploadingPhoto(true);
        updatedProfile = await uploadProfilePhoto(
          pendingPhoto,
          token,
        );
      }

      setProfile(
        updatedProfile,
      );
      setHasSavedContact(Boolean(updatedProfile.contact.trim()));
      setPendingPhoto(null);
      setPreviewPhotoUrl(null);

      notifyProfileUpdated(
        updatedProfile,
      );

      setSaved(true);

      window.setTimeout(() => {
        setSaved(false);
      }, 3000);
    } catch (err) {
      if (profileSavedBeforePhotoUpload) {
        setProfile(profileSavedBeforePhotoUpload);
        setHasSavedContact(
          Boolean(profileSavedBeforePhotoUpload.contact.trim()),
        );
        notifyProfileUpdated(profileSavedBeforePhotoUpload);
      }

      setError(
        err instanceof Error
          ? err.message
          : "Unable to save profile.",
      );
    } finally {
      setUploadingPhoto(false);
      setSaving(false);
    }
  };

  const savePreferences = async (
    values: {
      dark_mode: boolean;
      notifications_enabled: boolean;
      case_updates: boolean;
      system_notifications: boolean;
    },
  ) => {
    const token = getAuthToken();

    if (!token) {
      setError(
        "Your session has expired. Please log in again.",
      );
      return;
    }

    setSavingPreferences(true);
    setError("");

    try {
      const response = await fetch(
        `${API_BASE_URL}/settings/preferences`,
        {
          method: "PUT",
          headers: {
            Accept: "application/json",
            "Content-Type":
              "application/json",
            Authorization: `Bearer ${token}`,
          },
          body: JSON.stringify(values),
        },
      );

      const data =
        await response.json();

      if (!response.ok) {
        throw new Error(
          data.message ||
            "Unable to save preferences.",
        );
      }

      const updatedUser =
        data.user;

      setDarkMode(
        Boolean(
          updatedUser.dark_mode,
        ),
      );

      setNotificationsEnabled(
        Boolean(
          updatedUser.notifications_enabled,
        ),
      );

      setCaseUpdates(
        Boolean(
          updatedUser.case_updates,
        ),
      );

      setSystemNotifications(
        Boolean(
          updatedUser.system_notifications,
        ),
      );

      setProfile((current) =>
        current
          ? {
              ...current,
              dark_mode:
                Boolean(
                  updatedUser.dark_mode,
                ),
              notifications_enabled:
                Boolean(
                  updatedUser.notifications_enabled,
                ),
              case_updates:
                Boolean(
                  updatedUser.case_updates,
                ),
              system_notifications:
                Boolean(
                  updatedUser.system_notifications,
                ),
            }
          : current,
      );

      window.dispatchEvent(
        new CustomEvent(
          "viola-preferences-updated",
          {
            detail: {
              dark_mode:
                Boolean(
                  updatedUser.dark_mode,
                ),
              notifications_enabled:
                Boolean(
                  updatedUser.notifications_enabled,
                ),
              case_updates:
                Boolean(
                  updatedUser.case_updates,
                ),
              system_notifications:
                Boolean(
                  updatedUser.system_notifications,
                ),
            },
          },
        ),
      );
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Unable to save preferences.",
      );
    } finally {
      setSavingPreferences(false);
    }
  };

  const toggleDarkMode = async () => {
    const value = !darkMode;

    setDarkMode(value);

    await savePreferences({
      dark_mode: value,
      notifications_enabled:
        notificationsEnabled,
      case_updates:
        caseUpdates,
      system_notifications:
        systemNotifications,
    });
  };

  const toggleNotifications = async () => {
    const value =
      !notificationsEnabled;

    setNotificationsEnabled(
      value,
    );

    await savePreferences({
      dark_mode: darkMode,
      notifications_enabled:
        value,
      case_updates:
        value
          ? caseUpdates
          : false,
      system_notifications:
        value
          ? systemNotifications
          : false,
    });
  };

  const toggleCaseUpdates = async () => {
    if (!notificationsEnabled) {
      return;
    }

    const value = !caseUpdates;

    setCaseUpdates(value);

    await savePreferences({
      dark_mode: darkMode,
      notifications_enabled:
        notificationsEnabled,
      case_updates: value,
      system_notifications:
        systemNotifications,
    });
  };

  const toggleSystemNotifications =
    async () => {
      if (!notificationsEnabled) {
        return;
      }

      const value =
        !systemNotifications;

      setSystemNotifications(
        value,
      );

      await savePreferences({
        dark_mode: darkMode,
        notifications_enabled:
          notificationsEnabled,
        case_updates:
          caseUpdates,
        system_notifications:
          value,
      });
    };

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
      .toUpperCase() || "V";

  if (loading) {
    return (
      <div className="flex min-h-[400px] items-center justify-center">
        <p className="text-sm text-gray-500">
          Loading settings...
        </p>
      </div>
    );
  }

  if (!profile) {
    return (
      <div className="mx-auto w-full max-w-5xl">
        <div className="rounded-xl border border-red-200 bg-red-50 p-6 text-red-700">
          <p className="font-bold">
            Unable to load settings
          </p>

          <p className="mt-1 text-sm">
            {error ||
              "Unable to load your account information."}
          </p>
        </div>
      </div>
    );
  }

  const navigationGuide =
    profile.role === "teacher"
      ? [
          ["Dashboard", "View your overview and recent reports."],
          ["Students", "Search for students in your active advisory."],
          ["Violations", "Submit a student violation report for Guidance review."],
          ["Violation History", "Track your submitted reports and direct Guidance reports shared with you."],
        ]
      : profile.role === "parent"
        ? [
            ["Dashboard", "View your linked student's overview."],
            ["My Student", "Review your linked student's information."],
            ["Violations", "Review violation reports and updates for your linked student."],
          ]
        : [
            ["Dashboard", "Review the Guidance Office overview and recent activity."],
            ["Students", "Search and review student records."],
            ["Violations", "Review and manage reported violations."],
            ["Report Violation", "Record a violation reported directly to the Guidance Office."],
            ["Assessments", "Create and review student assessments."],
            ["Interventions", "Track guidance interventions and follow-up."],
            ...(profile.role === "guidance"
              ? [
                  ["Archive History", "Review archived cases."],
                  ["Reports", "View system reports."],
                  ["Account Management", "Manage system user accounts."],
                ]
              : []),
          ];

  return (
    <div className="mx-auto flex w-full max-w-5xl flex-col gap-7">
      <div>
        <p className="text-sm font-medium text-red-700 dark:text-red-400">
          Account Settings
        </p>

        <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
          Settings
        </h1>

        <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
          Manage your account, find help using VIOLA, and learn about the project.
        </p>
      </div>

      {error && (
        <div className="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700">
          {error}
        </div>
      )}

      <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <div className="border-b border-gray-200 px-6 py-5 dark:border-gray-700">
          <h2 className="font-bold text-gray-900 dark:text-white">
            Profile Information
          </h2>

          <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Update the information connected to your VIOLA account.
          </p>
        </div>

        <form
          onSubmit={handleSubmit}
          className="space-y-6 p-6"
        >
          <div className="flex flex-col gap-4 sm:flex-row sm:items-center">
            {previewPhotoUrl || profile.photo ? (
              <img
                src={previewPhotoUrl || profile.photo || undefined}
                alt="Profile"
                className="h-20 w-20 shrink-0 rounded-full object-cover ring-4 ring-gray-100 dark:ring-gray-700"
                onError={() => {
                  setError(
                    "Profile picture could not be displayed.",
                  );
                }}
              />
            ) : (
              <div className="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-gray-800 text-xl font-bold text-white dark:bg-gray-200 dark:text-gray-900">
                {initials}
              </div>
            )}

            <div>
              <p className="text-sm font-semibold text-gray-900 dark:text-white">
                Profile Picture
              </p>

              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                JPG, PNG, or WebP. Maximum file size is 5MB.
              </p>

              <label className="mt-3 inline-flex cursor-pointer items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">
                {uploadingPhoto
                  ? "Uploading..."
                  : "Change Picture"}

                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  onChange={
                    handlePhotoChange
                  }
                  disabled={
                    uploadingPhoto || saving
                  }
                  className="hidden"
                />
              </label>
            </div>
          </div>

          <div>
            <label
              htmlFor="name"
              className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
            >
              Full Name
            </label>

            <input
              id="name"
              name="name"
              type="text"
              value={profile.name}
              maxLength={ACCOUNT_NAME_MAX_LENGTH}
              autoComplete="name"
              disabled
              required
              className="w-full cursor-not-allowed rounded-lg border border-gray-200 bg-gray-100 px-4 py-3 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400"
            />
          </div>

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
              value={profile.email}
              onChange={
                handleProfileChange
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none transition focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
            />
          </div>

          <div>
            <label
              htmlFor="contact"
              className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
            >
              Contact Number
            </label>

            <input
              id="contact"
              name="contact"
              type="tel"
              value={profile.contact}
              inputMode="numeric"
              maxLength={11}
              pattern="[0-9]{11}"
              required={hasSavedContact}
              title={
                hasSavedContact
                  ? "Enter exactly 11 digits. A saved contact number cannot be removed here."
                  : "Enter exactly 11 digits, or leave this field blank."
              }
              onChange={
                handleProfileChange
              }
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none transition focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
            />
          </div>

          <div>
            <label
              htmlFor="role"
              className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200"
            >
              Account Type
            </label>

            <input
              id="role"
              type="text"
              value={getRoleName(
                profile.role,
              )}
              disabled
              className="w-full cursor-not-allowed rounded-lg border border-gray-200 bg-gray-100 px-4 py-3 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400"
            />
          </div>

          <div className="flex flex-col gap-3 border-t border-gray-200 pt-6 sm:flex-row sm:items-center sm:justify-end dark:border-gray-700">
            {saved && (
              <p className="text-sm font-medium text-green-600 dark:text-green-400">
                Changes saved successfully.
              </p>
            )}

            <button
              type="submit"
              disabled={saving}
              className="rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-60"
            >
              {saving
                ? "Saving..."
                : "Save Changes"}
            </button>
          </div>
        </form>
      </section>

      <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <div className="border-b border-gray-200 px-6 py-5 dark:border-gray-700">
          <h2 className="font-bold text-gray-900 dark:text-white">
            Security & Password
          </h2>

          <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Update your password to keep your account secure.
          </p>
        </div>

        <ChangePasswordForm mode="embedded" />
      </section>

      <section className="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <div className="border-b border-gray-200 px-6 py-5 dark:border-gray-700">
          <h2 className="font-bold text-gray-900 dark:text-white">
            Appearance
          </h2>

          <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Customize how VIOLA looks on your device.
          </p>
        </div>

        <div className="flex items-center justify-between gap-5 p-6">
          <div>
            <p className="text-sm font-semibold text-gray-900 dark:text-white">
              Dark Mode
            </p>

            <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
              Use a darker interface for comfortable viewing.
            </p>
          </div>

          <button
            type="button"
            onClick={toggleDarkMode}
            disabled={
              savingPreferences
            }
            className={`relative h-7 w-12 shrink-0 rounded-full ${
              darkMode
                ? "bg-red-700"
                : "bg-gray-300"
            }`}
          >
            <span
              className={`absolute top-1 h-5 w-5 rounded-full bg-white shadow-sm ${
                darkMode
                  ? "left-6"
                  : "left-1"
              }`}
            />
          </button>
        </div>
      </section>

      <section className="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <div className="border-b border-gray-200 px-6 py-5 dark:border-gray-700">
          <h2 className="font-bold text-gray-900 dark:text-white">
            Notifications
          </h2>

          <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Manage your VIOLA notification preferences.
          </p>
        </div>

        <div className="divide-y divide-gray-100 dark:divide-gray-700">
          <div className="flex items-center justify-between gap-5 p-6">
            <div>
              <p className="text-sm font-semibold text-gray-900 dark:text-white">
                Enable Notifications
              </p>

              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Receive notifications from VIOLA.
              </p>
            </div>

            <button
              type="button"
              onClick={
                toggleNotifications
              }
              disabled={
                savingPreferences
              }
              className={`relative h-7 w-12 shrink-0 rounded-full ${
                notificationsEnabled
                  ? "bg-red-700"
                  : "bg-gray-300"
              }`}
            >
              <span
                className={`absolute top-1 h-5 w-5 rounded-full bg-white shadow-sm ${
                  notificationsEnabled
                    ? "left-6"
                    : "left-1"
                }`}
              />
            </button>
          </div>

          <div
            className={`flex items-center justify-between gap-5 p-6 ${
              !notificationsEnabled
                ? "opacity-50"
                : ""
            }`}
          >
            <div>
              <p className="text-sm font-semibold text-gray-900 dark:text-white">
                Case Updates
              </p>

              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Receive updates regarding student cases.
              </p>
            </div>

            <button
              type="button"
              disabled={
                !notificationsEnabled ||
                savingPreferences
              }
              onClick={
                toggleCaseUpdates
              }
              className={`relative h-7 w-12 shrink-0 rounded-full ${
                caseUpdates
                  ? "bg-red-700"
                  : "bg-gray-300"
              }`}
            >
              <span
                className={`absolute top-1 h-5 w-5 rounded-full bg-white shadow-sm ${
                  caseUpdates
                    ? "left-6"
                    : "left-1"
                }`}
              />
            </button>
          </div>

          <div
            className={`flex items-center justify-between gap-5 p-6 ${
              !notificationsEnabled
                ? "opacity-50"
                : ""
            }`}
          >
            <div>
              <p className="text-sm font-semibold text-gray-900 dark:text-white">
                System Notifications
              </p>

              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Receive important system announcements.
              </p>
            </div>

            <button
              type="button"
              disabled={
                !notificationsEnabled ||
                savingPreferences
              }
              onClick={
                toggleSystemNotifications
              }
              className={`relative h-7 w-12 shrink-0 rounded-full ${
                systemNotifications
                  ? "bg-red-700"
                  : "bg-gray-300"
              }`}
            >
              <span
                className={`absolute top-1 h-5 w-5 rounded-full bg-white shadow-sm ${
                  systemNotifications
                    ? "left-6"
                    : "left-1"
                }`}
              />
            </button>
          </div>
        </div>
      </section>

      {/* THESIS CREDITS & TEAM AFFILIATION SECTION */}
      <section id="about" className="order-2 scroll-mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
        {/* Clickable Header Bar */}
        <div
          className={`flex flex-col gap-3 border-b border-gray-200 px-6 py-5 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700 ${
            isMobileViewport ? "cursor-pointer transition hover:bg-gray-50/75 dark:hover:bg-gray-700/30" : ""
          }`}
          onClick={
            isMobileViewport
              ? () => setCreditsExpanded((prev) => !prev)
              : undefined
          }
          role={isMobileViewport ? "button" : undefined}
          tabIndex={isMobileViewport ? 0 : undefined}
          onKeyDown={
            isMobileViewport
              ? (event) => {
                  if (event.key === "Enter" || event.key === " ") {
                    event.preventDefault();
                    setCreditsExpanded((prev) => !prev);
                  }
                }
              : undefined
          }
          aria-expanded={isMobileViewport ? creditsExpanded : true}
        >
          <div className="flex items-start gap-3">
            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-400">
              <svg
                className="h-4 w-4"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                strokeWidth={2}
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  d="M12 14l9-5-9-5-9 5 9 5z"
                />
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"
                />
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5"
                />
              </svg>
            </span>
            <div>
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="font-bold text-gray-900 dark:text-white">
                  About VIOLA & Thesis Credits
                </h2>
                <span className="inline-flex items-center gap-1.5 rounded-full border border-red-200 bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-300">
                  <span className="h-1.5 w-1.5 rounded-full bg-red-600 animate-pulse"></span>
                  {THESIS_CREDITS.academicYear}
                </span>
              </div>
              <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {THESIS_CREDITS.institutionName} • {THESIS_CREDITS.departmentOrCollege}
              </p>
            </div>
          </div>

          <div className="hidden items-center gap-2 self-start sm:self-center md:flex">
            <span className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-gray-700 shadow-xs transition hover:bg-gray-50 hover:text-red-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600 dark:hover:text-red-300">
              <span>Full Thesis Credits</span>
            </span>
          </div>
          <div className="flex items-center gap-2 self-start sm:self-center md:hidden">
            <span className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-gray-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200">
              <span>{creditsExpanded ? "Hide Details" : "View Full Credits"}</span>
              <svg
                className={`h-4 w-4 transition-transform duration-200 ${
                  creditsExpanded ? "rotate-180" : ""
                }`}
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                strokeWidth={2}
              >
                <path strokeLinecap="round" strokeLinejoin="round" d="M19 9l-7 7-7-7" />
              </svg>
            </span>
          </div>
        </div>

        {/* Visible Summary Strip (Always Visible) */}
        <div className="border-b border-gray-100 bg-gray-50/80 px-6 py-3.5 dark:border-gray-750 dark:bg-gray-800/60">
          <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-600 dark:text-gray-300">
              <span className="inline-flex items-center gap-1.5 font-medium">
                <span className="text-gray-400 dark:text-gray-500">Degree:</span>
                <span className="font-semibold text-gray-800 dark:text-gray-200">
                  {THESIS_CREDITS.degreeProgram}
                </span>
              </span>
              <span className="hidden text-gray-300 md:inline dark:text-gray-600">•</span>
              <span className="inline-flex items-center gap-1.5 font-medium">
                <span className="text-gray-400 dark:text-gray-500">Adviser:</span>
                <span className="font-semibold text-gray-800 dark:text-gray-200">
                  {THESIS_CREDITS.adviser.name}
                </span>
              </span>
            </div>

            <div className="flex items-center gap-3">
              <div className="flex -space-x-1.5 overflow-hidden">
                {THESIS_CREDITS.teamMembers.map((member, i) => {
                  const initial =
                    member.name.replace(/[\[\]]/g, "").trim().charAt(0).toUpperCase() || `${i + 1}`;
                  return (
                    <div
                      key={i}
                      title={`${member.name} (${member.role})`}
                      className="inline-flex h-6 w-6 items-center justify-center rounded-full bg-gradient-to-tr from-red-700 to-rose-500 text-[10px] font-bold text-white ring-2 ring-white dark:ring-gray-800"
                    >
                      {initial}
                    </div>
                  );
                })}
              </div>
              <span className="text-xs font-medium text-gray-500 dark:text-gray-400">
                {THESIS_CREDITS.teamMembers.length} Authors & Developers
              </span>
            </div>
          </div>
        </div>

        <div className="border-b border-gray-100 px-6 py-4 dark:border-gray-700">
          <h3 className="text-sm font-semibold text-gray-900 dark:text-white">
            About VIOLA
          </h3>
          <p className="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
            VIOLA is a student violation monitoring and guidance management
            system. It supports role-based reporting and review of student
            violations, case status tracking, guidance assessments and
            interventions, and notifications for relevant school community
            members.
          </p>
        </div>

        {/* Collapsible Details Body */}
        {(!isMobileViewport || creditsExpanded) && (
          <div className="space-y-6 p-6">
            {/* Institutional Affiliation & Project Banner */}
            <div className="rounded-xl border border-gray-200 bg-gradient-to-br from-gray-50 via-white to-red-50/20 p-5 dark:border-gray-700 dark:from-gray-800/90 dark:via-gray-800 dark:to-red-950/20">
              <div className="flex flex-col gap-1 pb-4 border-b border-gray-200 dark:border-gray-700">
                <span className="text-xs font-bold uppercase tracking-wider text-red-700 dark:text-red-400">
                  {THESIS_CREDITS.subtitle}
                </span>
                <h3 className="text-lg font-bold text-gray-900 dark:text-white">
                  {THESIS_CREDITS.projectTitle}
                </h3>
              </div>

              <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {/* Institution */}
                <div className="flex items-start gap-3 rounded-lg border border-gray-200/70 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
                  <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-400">
                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                      <path strokeLinecap="round" strokeLinejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                    </svg>
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold text-gray-500 dark:text-gray-400">Institution</p>
                    <p className="break-words text-sm font-bold text-gray-900 dark:text-white" title={THESIS_CREDITS.institutionName}>
                      {THESIS_CREDITS.institutionName}
                    </p>
                  </div>
                </div>

                {/* Department / College */}
                <div className="flex items-start gap-3 rounded-lg border border-gray-200/70 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
                  <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-400">
                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                      <path strokeLinecap="round" strokeLinejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold text-gray-500 dark:text-gray-400">College / Department</p>
                    <p className="break-words text-sm font-bold text-gray-900 dark:text-white" title={THESIS_CREDITS.departmentOrCollege}>
                      {THESIS_CREDITS.departmentOrCollege}
                    </p>
                  </div>
                </div>

                {/* Program */}
                <div className="flex items-start gap-3 rounded-lg border border-gray-200/70 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
                  <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-400">
                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                      <path strokeLinecap="round" strokeLinejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold text-gray-500 dark:text-gray-400">Degree Program</p>
                    <p className="break-words text-sm font-bold text-gray-900 dark:text-white" title={THESIS_CREDITS.degreeProgram}>
                      {THESIS_CREDITS.degreeProgram}
                    </p>
                  </div>
                </div>

                {/* Adviser */}
                <div className="flex items-start gap-3 rounded-lg border border-gray-200/70 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-800 sm:col-span-2 lg:col-span-2">
                  <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-400">
                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                      <path strokeLinecap="round" strokeLinejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold text-gray-500 dark:text-gray-400">Thesis Adviser</p>
                    <p className="break-words text-sm font-bold text-gray-900 dark:text-white" title={THESIS_CREDITS.adviser.name}>
                      {THESIS_CREDITS.adviser.name}
                    </p>
                    <p className="text-xs text-gray-500 dark:text-gray-400">{THESIS_CREDITS.adviser.role}</p>
                  </div>
                </div>

                {/* Academic Term */}
                <div className="flex items-start gap-3 rounded-lg border border-gray-200/70 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
                  <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-400">
                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                      <path strokeLinecap="round" strokeLinejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold text-gray-500 dark:text-gray-400">Academic Year</p>
                    <p className="text-sm font-bold text-gray-900 dark:text-white">
                      {THESIS_CREDITS.academicYear}
                    </p>
                  </div>
                </div>
              </div>
            </div>

            {/* Team Members List */}
            <div>
              <div className="mb-4 flex items-center justify-between">
                <div>
                  <h3 className="text-sm font-bold text-gray-900 dark:text-white">
                    Thesis Team Members
                  </h3>
                  <p className="text-xs text-gray-500 dark:text-gray-400">
                    Student researchers and developers responsible for system development.
                  </p>
                </div>
                <span className="rounded-md bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                  {THESIS_CREDITS.teamMembers.length} Members
                </span>
              </div>

              <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                {THESIS_CREDITS.teamMembers.map((member, idx) => {
                  const memberInitial =
                    member.name.replace(/[\[\]]/g, "").trim().charAt(0).toUpperCase() || `${idx + 1}`;
                  return (
                    <div
                      key={idx}
                      className="flex flex-col justify-between rounded-xl border border-gray-200 bg-white p-5 shadow-xs transition hover:border-red-300 hover:shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:hover:border-red-900/60"
                    >
                      <div>
                        <div className="flex items-start gap-3.5">
                          <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-red-700 to-rose-600 text-base font-bold text-white shadow-xs">
                            {memberInitial}
                          </div>
                          <div className="min-w-0 flex-1">
                            <h4 className="text-sm font-bold text-gray-900 dark:text-white truncate" title={member.name}>
                              {member.name}
                            </h4>
                            <span className="mt-1 inline-flex items-center rounded-md border border-red-200/80 bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-300">
                              {member.role}
                            </span>
                          </div>
                        </div>

                        <div className="mt-4 space-y-2 border-t border-gray-100 pt-3 text-xs text-gray-600 dark:border-gray-700/60 dark:text-gray-300">
                          <div className="flex items-center gap-2">
                            <svg className="h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                              <path strokeLinecap="round" strokeLinejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span className="truncate">{member.institution}</span>
                          </div>

                          <div className="flex items-center gap-2">
                            <svg className="h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                              <path strokeLinecap="round" strokeLinejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                            <span className="truncate">{member.email}</span>
                          </div>

                          <div className="flex items-start gap-2">
                            <svg className="mt-0.5 h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                              <path strokeLinecap="round" strokeLinejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                            </svg>
                            <span className="line-clamp-2">{member.contribution}</span>
                          </div>
                        </div>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>

            {/* Acknowledgments Box */}
            <div className="rounded-xl border border-dashed border-gray-300 bg-gray-50/70 p-4 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-400">
              <div className="flex items-start gap-2.5">
                <svg className="mt-0.5 h-4 w-4 shrink-0 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                  <path strokeLinecap="round" strokeLinejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <div>
                  <p className="font-semibold text-gray-800 dark:text-gray-200">
                    Research Acknowledgment
                  </p>
                  <p className="mt-0.5 leading-relaxed">
                    {THESIS_CREDITS.acknowledgment}
                  </p>
                </div>
              </div>
            </div>

            {/* Collapse button at bottom */}
            <div className="flex justify-center border-t border-gray-100 pt-4 dark:border-gray-700 md:hidden">
              <button
                type="button"
                onClick={() => setCreditsExpanded(false)}
                className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-600 shadow-xs transition hover:bg-gray-100 hover:text-red-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-red-400"
              >
                <span>Collapse Details</span>
                <svg
                  className="h-3.5 w-3.5"
                  fill="none"
                  viewBox="0 0 24 24"
                  stroke="currentColor"
                  strokeWidth={2}
                >
                  <path strokeLinecap="round" strokeLinejoin="round" d="M5 15l7-7 7 7" />
                </svg>
              </button>
            </div>
          </div>
        )}
      </section>

      <section
        id="help"
        className="order-1 scroll-mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
      >
        <div className="border-b border-gray-200 px-6 py-5 dark:border-gray-700">
          <h2 className="font-bold text-gray-900 dark:text-white">
            Help & Frequently Asked Questions
          </h2>
          <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Quick guidance for navigating your VIOLA portal.
          </p>
        </div>

        <div className="space-y-6 p-6">
          <div>
            <h3 className="mb-3 text-sm font-semibold text-gray-900 dark:text-white">
              How to navigate your portal
            </h3>
            <ol className="space-y-3">
              {navigationGuide.map(([label, description], index) => (
                <li
                  key={label}
                  className="flex gap-3 rounded-lg bg-gray-50 p-3 dark:bg-gray-900/60"
                >
                  <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-bold text-red-700 dark:bg-red-950/60 dark:text-red-300">
                    {index + 1}
                  </span>
                  <p className="text-sm text-gray-600 dark:text-gray-300">
                    <strong className="text-gray-900 dark:text-white">
                      {label}:
                    </strong>{" "}
                    {description}
                  </p>
                </li>
              ))}
            </ol>
            <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">
              Use the left sidebar on desktop or the menu/navigation controls on
              mobile. Select a notification from the bell to open its related
              section.
            </p>
          </div>

          <div>
            <h3 className="mb-3 text-sm font-semibold text-gray-900 dark:text-white">
              Frequently asked questions
            </h3>
            <div className="divide-y divide-gray-100 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
              <details className="group p-4">
                <summary className="cursor-pointer list-none pr-6 text-sm font-semibold text-gray-800 marker:hidden dark:text-gray-100">
                  How do I update my account information?
                </summary>
                <p className="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                  Edit your name, email, contact number, or profile picture in
                  Profile Information, then save your changes. Use Security &
                  Password to change your password.
                </p>
              </details>
              <details className="group border-t border-gray-100 p-4 dark:border-gray-700">
                <summary className="cursor-pointer list-none pr-6 text-sm font-semibold text-gray-800 marker:hidden dark:text-gray-100">
                  Where can I find a report or case update?
                </summary>
                <p className="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                  Open the notification bell and select the notification. It
                  takes you to the relevant portal section. Teachers can also
                  open Violation History from the sidebar to track reports.
                </p>
              </details>
              <details className="group border-t border-gray-100 p-4 dark:border-gray-700">
                <summary className="cursor-pointer list-none pr-6 text-sm font-semibold text-gray-800 marker:hidden dark:text-gray-100">
                  How do I change appearance or notification preferences?
                </summary>
                <p className="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                  Use the Appearance and Notifications sections on this page.
                  Changes are saved to your account preferences.
                </p>
              </details>
              <details className="group border-t border-gray-100 p-4 dark:border-gray-700">
                <summary className="cursor-pointer list-none pr-6 text-sm font-semibold text-gray-800 marker:hidden dark:text-gray-100">
                  What should I do if I cannot find a student or report?
                </summary>
                <p className="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                  Confirm that you are signed in to the correct account and
                  portal, then check the applicable student or violation
                  section. Contact the Guidance Office or system administrator
                  if you still need access.
                </p>
              </details>
            </div>
          </div>
        </div>
      </section>
    </div>
  );
}