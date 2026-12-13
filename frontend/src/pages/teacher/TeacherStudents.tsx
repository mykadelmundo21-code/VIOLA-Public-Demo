import { useEffect, useMemo, useRef, useState } from "react";
import Pagination from "../../components/Pagination";
import usePagination from "../../hooks/usePagination";

type Parent = {
  id: string | number;
  name: string;
  email: string | null;
  contact: string | null;
};

type Student = {
  id: string | number;
  enrollment_id: string | number;
  student_id: string;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  name: string;
  email: string | null;
  contact: string | null;
  grade_level: "Grade 11" | "Grade 12";
  section: string;
  school_year: string;
  status: "active" | "inactive";
  parent: Parent | null;
};

type StudentForm = {
  student_id: string;
  first_name: string;
  middle_name: string;
  last_name: string;
  email: string;
  contact: string;
  parent_name: string;
  parent_email: string;
  parent_contact: string;
  grade_level: "Grade 11" | "Grade 12" | "";
  section: string;
  school_year: string;
  status: "active" | "inactive";
};

import { API_BASE_URL } from "../../config/api";

function getAuthToken() {
  return (
    localStorage.getItem("viola_token") || sessionStorage.getItem("viola_token")
  );
}

const initialForm: StudentForm = {
  student_id: "",
  first_name: "",
  middle_name: "",
  last_name: "",
  email: "",
  contact: "",
  parent_name: "",
  parent_email: "",
  parent_contact: "",
  grade_level: "",
  section: "",
  school_year: "",
  status: "active",
};

export default function TeacherStudents() {
  const [students, setStudents] = useState<Student[]>([]);
  const [currentSchoolYear, setCurrentSchoolYear] = useState("");
  const [search, setSearch] = useState("");
  const [gradeFilter, setGradeFilter] = useState("All");

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  const [showAddMenu, setShowAddMenu] = useState(false);
  const [showOneStudent, setShowOneStudent] = useState(false);
  const [showBulkUpload, setShowBulkUpload] = useState(false);

  const [form, setForm] = useState<StudentForm>(initialForm);
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState("");
  const [successMessage, setSuccessMessage] = useState("");

  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);

  const [uploadResult, setUploadResult] = useState<{
    created_count: number;
    reused_count: number;
    new_identity_count: number;
    duplicate_count: number;
    invalid_count: number;
    duplicates?: {
      row: number;
      student_id: string;
      school_year?: string;
      reason?: string;
    }[];
    invalid_rows?: {
      row: number;
      student_id: string;
      errors: string[];
    }[];
  } | null>(null);

  const [selectedStudent, setSelectedStudent] = useState<Student | null>(null);

  const [showStudentDetails, setShowStudentDetails] = useState(false);

  const [editingStudent, setEditingStudent] = useState(false);

  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const addMenuRef = useRef<HTMLDivElement | null>(null);

  const getHeaders = () => {
    const token = getAuthToken();

    return {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    };
  };

  const fetchStudents = async () => {
    const token = getAuthToken();

    if (!token) {
      setError("You are not authenticated. Please log in again.");
      setLoading(false);
      return;
    }

    try {
      setLoading(true);
      setError("");

      const response = await fetch(`${API_BASE_URL}/teacher/students`, {
        method: "GET",
        headers: getHeaders(),
      });

      const data = await response.json();

      if (!response.ok) {
        throw new Error(data.message || "Unable to load students.");
      }

      if (data.current_school_year) {
        setCurrentSchoolYear(data.current_school_year);
      }

      setStudents(data.students || []);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Unable to load students.");
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchStudents();
  }, []);

  useEffect(() => {
    if (!showAddMenu) return;

    const handleOutsidePointerDown = (event: PointerEvent) => {
      if (
        event.target instanceof Node &&
        !addMenuRef.current?.contains(event.target)
      ) {
        setShowAddMenu(false);
      }
    };

    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setShowAddMenu(false);
      }
    };

    document.addEventListener("pointerdown", handleOutsidePointerDown);
    document.addEventListener("keydown", handleEscape);

    return () => {
      document.removeEventListener("pointerdown", handleOutsidePointerDown);
      document.removeEventListener("keydown", handleEscape);
    };
  }, [showAddMenu]);

  const filteredStudents = useMemo(() => {
    const searchTerm = search.toLowerCase().trim();

    return students.filter((student) => {
      const matchesSearch =
        student.name.toLowerCase().includes(searchTerm) ||
        student.student_id.toLowerCase().includes(searchTerm) ||
        student.section.toLowerCase().includes(searchTerm);

      const matchesGrade =
        gradeFilter === "All" || student.grade_level === gradeFilter;

      return matchesSearch && matchesGrade;
    });
  }, [students, search, gradeFilter]);
  const studentPagination = usePagination(filteredStudents);

  const activeStudents = students.filter(
    (student) => student.status === "active",
  );

  const handleFormChange = (field: keyof StudentForm, value: string) => {
    setForm((current) => ({
      ...current,
      [field]: value,
    }));
  };

  const openOneStudent = () => {
    setShowAddMenu(false);
    setShowBulkUpload(false);
    setShowOneStudent(true);
    setForm({
      ...initialForm,
      school_year: currentSchoolYear,
    });
    setFormError("");
    setSuccessMessage("");
  };

  const openBulkUpload = () => {
    setShowAddMenu(false);
    setShowOneStudent(false);
    setShowBulkUpload(true);
    setUploadFile(null);
    setUploadResult(null);
    setFormError("");
    setSuccessMessage("");

    if (fileInputRef.current) {
      fileInputRef.current.value = "";
    }
  };

  const openStudentDetails = (student: Student) => {
    setSelectedStudent(student);
    setShowStudentDetails(true);
    setEditingStudent(false);
    setFormError("");
    setSuccessMessage("");
  };

  const startEditingStudent = () => {
    if (!selectedStudent) return;

    setForm({
      student_id: selectedStudent.student_id,
      first_name: selectedStudent.first_name,
      middle_name: selectedStudent.middle_name || "",
      last_name: selectedStudent.last_name,
      email: selectedStudent.email || "",
      contact: selectedStudent.contact || "",
      parent_name: selectedStudent.parent?.name || "",
      parent_email: selectedStudent.parent?.email || "",
      parent_contact: selectedStudent.parent?.contact || "",
      grade_level: selectedStudent.grade_level,
      section: selectedStudent.section,
      school_year: selectedStudent.school_year,
      status: selectedStudent.status,
    });

    setEditingStudent(true);
    setFormError("");
    setSuccessMessage("");
  };

  const closeStudentDetails = () => {
    if (saving) return;

    setShowStudentDetails(false);
    setSelectedStudent(null);
    setEditingStudent(false);
    setFormError("");
    setSuccessMessage("");
  };

  const closeModals = () => {
    if (saving || uploading) return;

    setShowOneStudent(false);
    setShowBulkUpload(false);
    setShowAddMenu(false);
    setFormError("");
    setSuccessMessage("");
    setUploadFile(null);
    setUploadResult(null);
  };

  const handleAddStudent = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();

    const token = getAuthToken();

    if (!token) {
      setFormError("Your session has expired. Please log in again.");
      return;
    }

    try {
      setSaving(true);
      setFormError("");
      setSuccessMessage("");

      const response = await fetch(`${API_BASE_URL}/teacher/students`, {
        method: "POST",
        headers: {
          ...getHeaders(),
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          student_id: form.student_id.trim(),
          first_name: form.first_name.trim(),
          middle_name: form.middle_name.trim() || null,
          last_name: form.last_name.trim(),
          email: form.email.trim() || null,
          contact: form.contact.trim() || null,
          parent_name: form.parent_name.trim(),
          parent_email: form.parent_email.trim() || null,
          parent_contact: form.parent_contact.trim() || null,
          grade_level: form.grade_level,
          section: form.section.trim(),
          school_year: form.school_year.trim(),
        }),
      });

      const data = await response.json();

      if (!response.ok) {
        if (response.status === 422 && data.errors) {
          const firstError = Object.values(data.errors).flat()[0];

          throw new Error(
            typeof firstError === "string"
              ? firstError
              : "Please check the information entered.",
          );
        }

        throw new Error(data.message || "Unable to add student.");
      }

      setSuccessMessage("Student added successfully.");
      setForm({
        ...initialForm,
        school_year: currentSchoolYear,
      });

      await fetchStudents();
    } catch (err) {
      setFormError(
        err instanceof Error ? err.message : "Unable to add student.",
      );
    } finally {
      setSaving(false);
    }
  };

  const handleUpdateStudent = async (
    event: React.FormEvent<HTMLFormElement>,
  ) => {
    event.preventDefault();

    if (!selectedStudent) return;

    const token = getAuthToken();

    if (!token) {
      setFormError("Your session has expired. Please log in again.");
      return;
    }

    try {
      setSaving(true);
      setFormError("");
      setSuccessMessage("");

      const response = await fetch(
        `${API_BASE_URL}/teacher/students/${selectedStudent.enrollment_id}`,
        {
          method: "PUT",
          headers: {
            ...getHeaders(),
            "Content-Type": "application/json",
          },
          body: JSON.stringify({
            student_id: form.student_id.trim(),
            first_name: form.first_name.trim(),
            middle_name: form.middle_name.trim() || null,
            last_name: form.last_name.trim(),
            email: form.email.trim() || null,
            contact: form.contact.trim() || null,
            parent_name: form.parent_name.trim(),
            parent_email: form.parent_email.trim() || null,
            parent_contact: form.parent_contact.trim() || null,
            grade_level: form.grade_level,
            section: form.section.trim(),
            school_year: form.school_year.trim(),
            status: form.status,
          }),
        },
      );

      const data = await response.json();

      if (!response.ok) {
        if (response.status === 422 && data.errors) {
          const firstError = Object.values(data.errors).flat()[0];

          throw new Error(
            typeof firstError === "string"
              ? firstError
              : "Please check the information entered.",
          );
        }

        throw new Error(data.message || "Unable to update student.");
      }

      const updatedStudent = data.student as Student;

      setSelectedStudent(updatedStudent);
      setSuccessMessage("Student information updated successfully.");
      setEditingStudent(false);

      await fetchStudents();
    } catch (err) {
      setFormError(
        err instanceof Error ? err.message : "Unable to update student.",
      );
    } finally {
      setSaving(false);
    }
  };

  const handleBulkUpload = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();

    if (!uploadFile) {
      setFormError("Please select an SF-1 Excel file or a CSV file.");
      return;
    }

    const token = getAuthToken();

    if (!token) {
      setFormError("Your session has expired. Please log in again.");
      return;
    }

    try {
      setUploading(true);
      setFormError("");
      setSuccessMessage("");
      setUploadResult(null);

      const formData = new FormData();
      formData.append("file", uploadFile);

      const response = await fetch(`${API_BASE_URL}/teacher/students/bulk`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          Authorization: `Bearer ${token}`,
        },
        body: formData,
      });

      const data = await response.json();

      if (!response.ok) {
        throw new Error(data.message || "Unable to upload students.");
      }

      setUploadResult({
        created_count: data.created_count || 0,
        reused_count: data.reused_count || 0,
        new_identity_count: data.new_identity_count || 0,
        duplicate_count: data.duplicate_count || 0,
        invalid_count: data.invalid_count || 0,
        duplicates: data.duplicates || [],
        invalid_rows: data.invalid_rows || [],
      });

      setSuccessMessage("Student upload completed successfully.");

      await fetchStudents();
    } catch (err) {
      setFormError(
        err instanceof Error ? err.message : "Unable to upload students.",
      );
    } finally {
      setUploading(false);
    }
  };

  const downloadTemplate = () => {
    const link = document.createElement("a");

    link.href = `${import.meta.env.BASE_URL}templates/SF-1-TEMPLATE.xls`;
    link.download = "SF-1-TEMPLATE.xls";

    document.body.appendChild(link);
    link.click();
    link.remove();
  };

  const renderStudentForm = (isEdit: boolean) => (
    <form
      onSubmit={isEdit ? handleUpdateStudent : handleAddStudent}
      className={
        isEdit
          ? "min-h-0 flex-1 space-y-6 overflow-y-auto overscroll-contain p-4 sm:p-6"
          : "space-y-6 p-4 sm:p-6"
      }
    >
      {formError && (
        <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 dark:border-red-900/60 dark:bg-red-950/30">
          <p className="text-xs font-medium text-red-700 dark:text-red-400">
            {formError}
          </p>
        </div>
      )}

      {successMessage && (
        <div className="rounded-lg border border-green-200 bg-green-50 px-4 py-3 dark:border-green-900/60 dark:bg-green-950/30">
          <p className="text-xs font-medium text-green-700 dark:text-green-400">
            {successMessage}
          </p>
        </div>
      )}

      <div>
        <h3 className="mb-4 text-sm font-bold text-gray-900 dark:text-white">
          Student Information
        </h3>

        <div className="grid gap-5 sm:grid-cols-2">
          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Student ID
            </label>

            <input
              type="text"
              value={form.student_id}
              onChange={(event) =>
                handleFormChange("student_id", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Grade Level
            </label>

            <select
              value={form.grade_level}
              onChange={(event) =>
                handleFormChange("grade_level", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
            >
              <option value="">Select grade level</option>
              <option value="Grade 11">Grade 11</option>
              <option value="Grade 12">Grade 12</option>
            </select>
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              First Name
            </label>

            <input
              type="text"
              value={form.first_name}
              onChange={(event) =>
                handleFormChange("first_name", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Middle Name
            </label>

            <input
              type="text"
              value={form.middle_name}
              onChange={(event) =>
                handleFormChange("middle_name", event.target.value)
              }
              placeholder="Optional"
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Last Name
            </label>

            <input
              type="text"
              value={form.last_name}
              onChange={(event) =>
                handleFormChange("last_name", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Student Email
            </label>

            <input
              type="email"
              value={form.email}
              onChange={(event) =>
                handleFormChange("email", event.target.value)
              }
              placeholder="Optional"
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Student Contact
            </label>

            <input
              type="tel"
              value={form.contact}
              onChange={(event) =>
                handleFormChange("contact", event.target.value)
              }
              placeholder="Optional"
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Section
            </label>

            <input
              type="text"
              value={form.section}
              onChange={(event) =>
                handleFormChange("section", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              School Year
            </label>

            <input
              type="text"
              value={form.school_year}
              onChange={(event) =>
                handleFormChange("school_year", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          {isEdit && (
            <div>
              <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
                Status
              </label>

              <select
                value={form.status}
                onChange={(event) =>
                  handleFormChange("status", event.target.value)
                }
                required
                className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
              >
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
          )}
        </div>
      </div>

      <div className="border-t border-gray-200 pt-6 dark:border-gray-800">
        <h3 className="mb-1 text-sm font-bold text-gray-900 dark:text-white">
          Parent/Guardian Information
        </h3>

        <p className="mb-4 text-xs text-gray-500 dark:text-gray-400">
          Parent/Guardian name is required. Email and contact are optional.
        </p>

        <div className="grid gap-5 sm:grid-cols-2">
          <div className="sm:col-span-2">
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Parent/Guardian Name
            </label>

            <input
              type="text"
              value={form.parent_name}
              onChange={(event) =>
                handleFormChange("parent_name", event.target.value)
              }
              required
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Parent/Guardian Email
            </label>

            <input
              type="email"
              value={form.parent_email}
              onChange={(event) =>
                handleFormChange("parent_email", event.target.value)
              }
              placeholder="Optional"
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>

          <div>
            <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
              Parent/Guardian Contact
            </label>

            <input
              type="tel"
              value={form.parent_contact}
              onChange={(event) =>
                handleFormChange("parent_contact", event.target.value)
              }
              placeholder="Optional"
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
            />
          </div>
        </div>
      </div>

      <div className="flex flex-col-reverse gap-3 border-t border-gray-200 pt-5 sm:flex-row sm:justify-end dark:border-gray-800">
        <button
          type="button"
          onClick={isEdit ? () => setEditingStudent(false) : closeModals}
          disabled={saving}
          className="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 disabled:opacity-50 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
        >
          Cancel
        </button>

        <button
          type="submit"
          disabled={saving}
          className="min-h-11 w-full rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
        >
          {saving
            ? isEdit
              ? "Saving..."
              : "Adding..."
            : isEdit
              ? "Save Changes"
              : "Add Student"}
        </button>
      </div>
    </form>
  );

  return (
    <div className="space-y-5 sm:space-y-7">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div className="min-w-0">
          <div className="flex items-center gap-2">
            <p className="text-sm font-medium text-red-700 dark:text-red-400">
              Teacher Portal
            </p>
            <span className="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-950/60 dark:text-red-300">
              SY {currentSchoolYear}
            </span>
          </div>

          <h1 className="mt-1 text-2xl font-bold tracking-tight text-gray-900 dark:text-white md:text-3xl">
            My Students
          </h1>

          <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
            View active students enrolled in your classes for School Year {currentSchoolYear}.
          </p>
        </div>

        <div ref={addMenuRef} className="relative w-full sm:w-auto">
          <button
            type="button"
            onClick={() => setShowAddMenu((current) => !current)}
            className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-red-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 sm:w-auto"
          >
            <span className="text-lg leading-none">+</span>
            Add Student
          </button>

          {showAddMenu && (
            <div className="absolute right-0 z-30 mt-2 w-full min-w-64 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900 sm:w-64">
              <button
                type="button"
                onClick={openOneStudent}
                className="flex w-full items-start gap-3 px-4 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-gray-800"
              >
                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-400">
                  +
                </div>

                <div>
                  <p className="text-sm font-semibold text-gray-900 dark:text-white">
                    Add One Student
                  </p>

                  <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    Add a single student record.
                  </p>
                </div>
              </button>

              <button
                type="button"
                onClick={openBulkUpload}
                className="flex w-full items-start gap-3 border-t border-gray-100 px-4 py-3 text-left transition hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800"
              >
                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                  ↑
                </div>

                <div>
                  <p className="text-sm font-semibold text-gray-900 dark:text-white">
                    Bulk Upload
                  </p>

                  <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    Upload CSV or Excel file.
                  </p>
                </div>
              </button>
            </div>
          )}
        </div>
      </div>

      {error && (
        <div className="rounded-xl border border-red-200 bg-red-50 px-5 py-4 dark:border-red-900/60 dark:bg-red-950/30">
          <p className="text-sm font-semibold text-red-800 dark:text-red-300">
            Unable to load students
          </p>

          <p className="mt-1 text-xs text-red-700 dark:text-red-400">{error}</p>

          <button
            type="button"
            onClick={fetchStudents}
            className="mt-3 text-xs font-semibold text-red-700 underline dark:text-red-400"
          >
            Try again
          </button>
        </div>
      )}

      <div className="viola-stat-grid grid grid-cols-2 gap-3 sm:grid-cols-2 sm:gap-4">
        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Total Students
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading ? "—" : students.length}
          </p>

          <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
            Assigned for SY {currentSchoolYear}
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
          <p className="text-sm font-medium text-gray-500 dark:text-gray-400">
            Active Students
          </p>

          <p className="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
            {loading ? "—" : activeStudents.length}
          </p>

          <p className="mt-1 text-xs text-green-600 dark:text-green-400">
            Active in SY {currentSchoolYear}
          </p>
        </div>
      </div>

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <div className="border-b border-gray-200 p-4 sm:p-5 dark:border-gray-800">
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="relative w-full sm:max-w-md">
              <svg
                className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
              >
                <circle cx="11" cy="11" r="8" />
                <path d="m21 21-4.3-4.3" />
              </svg>

              <input
                type="text"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Search student..."
                className="w-full rounded-lg border border-gray-300 bg-white py-2.5 pl-10 pr-4 text-sm text-gray-900 outline-none placeholder:text-gray-400 focus:border-red-600 focus:ring-2 focus:ring-red-100 dark:border-gray-700 dark:bg-gray-800 dark:text-white dark:placeholder:text-gray-500"
              />
            </div>

            <select
              value={gradeFilter}
              onChange={(event) => setGradeFilter(event.target.value)}
              className="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-700 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-100 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
            >
              <option value="All">All Grade Levels</option>
              <option value="Grade 11">Grade 11</option>
              <option value="Grade 12">Grade 12</option>
            </select>
          </div>
        </div>

        <div className="hidden overflow-x-auto sm:block">
          <table className="w-full min-w-250 text-left text-sm">
            <thead className="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 dark:bg-gray-800/70 dark:text-gray-400">
              <tr>
                <th className="px-6 py-4 font-semibold">Student</th>

                <th className="px-6 py-4 font-semibold">Student ID</th>

                <th className="px-6 py-4 font-semibold">Grade & Section</th>

                <th className="px-6 py-4 font-semibold">School Year</th>

                <th className="px-6 py-4 font-semibold">Parent/Guardian</th>

                <th className="px-6 py-4 font-semibold">Status</th>

                <th className="px-6 py-4 text-right font-semibold">Action</th>
              </tr>
            </thead>

            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
              {loading ? (
                <tr>
                  <td colSpan={7} className="px-6 py-12 text-center">
                    <p className="font-semibold text-gray-700 dark:text-gray-300">
                      Loading students...
                    </p>
                  </td>
                </tr>
              ) : (
                <>
                  {studentPagination.pageItems.map((student) => (
                    <tr
                      key={student.id}
                      className="transition hover:bg-gray-50 dark:hover:bg-gray-800/50"
                    >
                      <td className="px-6 py-4">
                        <div className="flex items-center gap-3">
                          <div className="flex h-9 w-9 items-center justify-center rounded-full bg-gray-800 text-xs font-bold text-white dark:bg-gray-700">
                            {student.name
                              .split(" ")
                              .map((name) => name[0])
                              .slice(0, 2)
                              .join("")
                              .toUpperCase()}
                          </div>

                          <div>
                            <p className="font-semibold text-gray-900 dark:text-white">
                              {student.name}
                            </p>

                            {student.email && (
                              <p className="mt-0.5 text-xs text-gray-400 dark:text-gray-500">
                                {student.email}
                              </p>
                            )}
                          </div>
                        </div>
                      </td>

                      <td className="px-6 py-4 text-gray-500 dark:text-gray-400">
                        {student.student_id}
                      </td>

                      <td className="px-6 py-4 text-gray-600 dark:text-gray-300">
                        {student.grade_level} - {student.section}
                      </td>

                      <td className="px-6 py-4 text-gray-600 dark:text-gray-300">
                        {student.school_year}
                      </td>

                      <td className="px-6 py-4">
                        {student.parent ? (
                          <div>
                            <p className="font-medium text-gray-700 dark:text-gray-300">
                              {student.parent.name}
                            </p>

                            {student.parent.contact && (
                              <p className="mt-0.5 text-xs text-gray-400 dark:text-gray-500">
                                {student.parent.contact}
                              </p>
                            )}
                          </div>
                        ) : (
                          <span className="text-xs text-gray-400">
                            No parent/guardian
                          </span>
                        )}
                      </td>

                      <td className="px-6 py-4">
                        <span
                          className={`inline-flex rounded-full px-3 py-1 text-xs font-semibold ${
                            student.status === "active"
                              ? "bg-green-50 text-green-700 dark:bg-green-950/40 dark:text-green-400"
                              : "bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400"
                          }`}
                        >
                          {student.status === "active" ? "Active" : "Inactive"}
                        </span>
                      </td>

                      <td className="px-6 py-4 text-right">
                        <button
                          type="button"
                          onClick={() => openStudentDetails(student)}
                          className="font-semibold text-red-700 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                        >
                          View
                        </button>
                      </td>
                    </tr>
                  ))}

                  {filteredStudents.length === 0 && (
                    <tr>
                      <td colSpan={7} className="px-6 py-12 text-center">
                        <p className="font-semibold text-gray-700 dark:text-gray-300">
                          No students found
                        </p>

                        <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                          {students.length === 0
                            ? "Add a student or upload a student list to get started."
                            : "Try changing your search or filter."}
                        </p>
                      </td>
                    </tr>
                  )}
                </>
              )}
            </tbody>
          </table>
        </div>

        <div className="divide-y divide-gray-100 sm:hidden dark:divide-gray-800">
          {loading ? (
            <div className="px-4 py-12 text-center">
              <p className="font-semibold text-gray-700 dark:text-gray-300">
                Loading students...
              </p>
            </div>
          ) : filteredStudents.length === 0 ? (
            <div className="px-4 py-12 text-center">
              <p className="font-semibold text-gray-700 dark:text-gray-300">
                No students found
              </p>
              <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                {students.length === 0
                  ? "Add a student or upload a student list to get started."
                  : "Try changing your search or filter."}
              </p>
            </div>
          ) : (
            studentPagination.pageItems.map((student) => (
              <article
                key={student.id}
                className="p-4"
              >
                <div className="flex items-start gap-3">
                  <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gray-800 text-xs font-bold text-white dark:bg-gray-700">
                    {student.name
                      .split(" ")
                      .map((name) => name[0])
                      .slice(0, 2)
                      .join("")
                      .toUpperCase()}
                  </div>

                  <div className="min-w-0 flex-1">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <h2 className="truncate text-sm font-bold text-gray-900 dark:text-white">
                          {student.name}
                        </h2>
                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                          ID: {student.student_id}
                        </p>
                      </div>
                      <span
                        className={`shrink-0 rounded-full px-2 py-1 text-[10px] font-bold ${
                          student.status === "active"
                            ? "bg-green-50 text-green-700 dark:bg-green-950/40 dark:text-green-400"
                            : "bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400"
                        }`}
                      >
                        {student.status === "active" ? "Active" : "Inactive"}
                      </span>
                    </div>

                    <div className="mt-3 grid grid-cols-2 gap-2 text-xs">
                      <div className="rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-800">
                        <p className="text-[10px] uppercase tracking-wide text-gray-400">
                          Grade & Section
                        </p>
                        <p className="mt-1 font-semibold text-gray-700 dark:text-gray-200">
                          {student.grade_level} - {student.section}
                        </p>
                      </div>
                      <div className="rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-800">
                        <p className="text-[10px] uppercase tracking-wide text-gray-400">
                          School Year
                        </p>
                        <p className="mt-1 font-semibold text-gray-700 dark:text-gray-200">
                          {student.school_year}
                        </p>
                      </div>
                    </div>

                    {student.parent && (
                      <p className="mt-2 truncate text-xs text-gray-500 dark:text-gray-400">
                        Guardian: <span className="font-semibold">{student.parent.name}</span>
                      </p>
                    )}

                    <button
                      type="button"
                      onClick={() => openStudentDetails(student)}
                      className="viola-mobile-action mt-3"
                    >
                      View Student
                    </button>
                  </div>
                </div>
              </article>
            ))
          )}
        </div>

        <Pagination {...studentPagination.pagination} />
      </div>

      {showOneStudent && (
        <div
          className="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-0 sm:items-center sm:p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              closeModals();
            }
          }}
        >
          <div className="max-h-[calc(100dvh-0.5rem)] w-full max-w-3xl overflow-y-auto rounded-t-2xl bg-white shadow-xl sm:max-h-[90vh] sm:rounded-2xl dark:border dark:border-gray-800 dark:bg-gray-900">
            <div className="sticky top-0 z-10 flex items-start justify-between border-b border-gray-200 bg-white px-4 py-4 dark:border-gray-800 dark:bg-gray-900 sm:static sm:px-6 sm:py-5">
              <div>
                <h2 className="text-lg font-bold text-gray-900 dark:text-white">
                  Add One Student
                </h2>

                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  Student and Parent/Guardian information.
                </p>
              </div>

              <button
                type="button"
                onClick={closeModals}
                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-xl text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200"
              >
                ×
              </button>
            </div>

            {renderStudentForm(false)}
          </div>
        </div>
      )}

      {showStudentDetails && selectedStudent && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-2 sm:p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              closeStudentDetails();
            }
          }}
        >
          <div className="flex max-h-[calc(100dvh-1rem)] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl dark:border dark:border-gray-800 dark:bg-gray-900 sm:max-h-[90vh]">
            <div className="flex shrink-0 items-start justify-between gap-3 border-b border-gray-200 px-4 py-4 dark:border-gray-800 sm:px-6 sm:py-5">
              <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-red-700 dark:text-red-400">
                  Student Details
                </p>

                <h2 className="mt-1 text-xl font-bold text-gray-900 dark:text-white">
                  {selectedStudent.name}
                </h2>

                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  {selectedStudent.student_id}
                </p>
              </div>

              <button
                type="button"
                onClick={closeStudentDetails}
                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-xl text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200"
              >
                ×
              </button>
            </div>

            {editingStudent ? (
              renderStudentForm(true)
            ) : (
              <div className="min-h-0 space-y-6 overflow-y-auto p-4 sm:p-6">
                {formError && (
                  <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 dark:border-red-900/60 dark:bg-red-950/30">
                    <p className="text-xs font-medium text-red-700 dark:text-red-400">
                      {formError}
                    </p>
                  </div>
                )}

                {successMessage && (
                  <div className="rounded-lg border border-green-200 bg-green-50 px-4 py-3 dark:border-green-900/60 dark:bg-green-950/30">
                    <p className="text-xs font-medium text-green-700 dark:text-green-400">
                      {successMessage}
                    </p>
                  </div>
                )}

                <div>
                  <h3 className="mb-4 text-sm font-bold text-gray-900 dark:text-white">
                    Student Information
                  </h3>

                  <div className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 sm:gap-4">
                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Student ID
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.student_id}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Email
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.email || "Not provided"}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Full Name
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.name}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Contact
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.contact || "Not provided"}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Grade Level
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.grade_level}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Section
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.section}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        School Year
                      </p>
                      <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                        {selectedStudent.school_year}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                      <p className="text-xs text-gray-400 dark:text-gray-500">
                        Status
                      </p>
                      <span
                        className={`mt-1 inline-flex rounded-full px-3 py-1 text-xs font-semibold ${
                          selectedStudent.status === "active"
                            ? "bg-green-50 text-green-700 dark:bg-green-950/40 dark:text-green-400"
                            : "bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400"
                        }`}
                      >
                        {selectedStudent.status === "active"
                          ? "Active"
                          : "Inactive"}
                      </span>
                    </div>
                  </div>
                </div>

                <div className="border-t border-gray-200 pt-6 dark:border-gray-800">
                  <h3 className="mb-4 text-sm font-bold text-gray-900 dark:text-white">
                    Parent/Guardian Information
                  </h3>

                  {selectedStudent.parent ? (
                    <div className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 sm:gap-4">
                      <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                        <p className="text-xs text-gray-400 dark:text-gray-500">
                          Name
                        </p>
                        <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                          {selectedStudent.parent.name}
                        </p>
                      </div>

                      <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                        <p className="text-xs text-gray-400 dark:text-gray-500">
                          Email
                        </p>
                        <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                          {selectedStudent.parent.email || "Not provided"}
                        </p>
                      </div>

                      <div className="rounded-lg bg-gray-50 p-3 sm:p-4 dark:bg-gray-800">
                        <p className="text-xs text-gray-400 dark:text-gray-500">
                          Contact
                        </p>
                        <p className="mt-1 break-words text-sm font-semibold text-gray-900 dark:text-white">
                          {selectedStudent.parent.contact || "Not provided"}
                        </p>
                      </div>
                    </div>
                  ) : (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-3 sm:px-4 dark:border-amber-900/50 dark:bg-amber-950/30">
                      <p className="text-sm font-semibold text-amber-800 dark:text-amber-300">
                        No parent/guardian information
                      </p>

                      <p className="mt-1 text-xs text-amber-700 dark:text-amber-400">
                        Use Edit to add the parent/guardian information.
                      </p>
                    </div>
                  )}
                </div>

                <div className="flex flex-col-reverse gap-3 border-t border-gray-200 pt-5 sm:flex-row sm:justify-end dark:border-gray-800">
                  <button
                    type="button"
                    onClick={closeStudentDetails}
                    className="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                  >
                    Close
                  </button>

                  <button
                    type="button"
                    onClick={startEditingStudent}
                    className="min-h-11 w-full rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 sm:w-auto"
                  >
                    Edit Student
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {showBulkUpload && (
        <div
          className="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-0 sm:items-center sm:p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
              closeModals();
            }
          }}
        >
          <div className="max-h-[calc(100dvh-0.5rem)] w-full max-w-2xl overflow-y-auto rounded-t-2xl bg-white shadow-xl sm:max-h-[90vh] sm:rounded-2xl dark:border dark:border-gray-800 dark:bg-gray-900">
            <div className="sticky top-0 z-10 flex items-start justify-between border-b border-gray-200 bg-white px-4 py-4 dark:border-gray-800 dark:bg-gray-900 sm:static sm:px-6 sm:py-5">
              <div>
                <h2 className="text-lg font-bold text-gray-900 dark:text-white">
                  Bulk Upload Students
                </h2>

                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  Upload the filled SF-1 Excel file from DepEd to enroll
                  students automatically. The source file will not be stored.
                </p>
              </div>

              <button
                type="button"
                onClick={closeModals}
                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-xl text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200"
              >
                ×
              </button>
            </div>

            <form onSubmit={handleBulkUpload} className="space-y-5 p-4 sm:p-6">
              {formError && (
                <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 dark:border-red-900/60 dark:bg-red-950/30">
                  <p className="text-xs font-medium text-red-700 dark:text-red-400">
                    {formError}
                  </p>
                </div>
              )}

              {successMessage && (
                <div className="rounded-lg border border-green-200 bg-green-50 px-4 py-3 dark:border-green-900/60 dark:bg-green-950/30">
                  <p className="text-xs font-medium text-green-700 dark:text-green-400">
                    {successMessage}
                  </p>
                </div>
              )}

              <div className="rounded-xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-700 dark:bg-gray-800/60">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <p className="text-sm font-semibold text-gray-900 dark:text-white">
                      Need the template?
                    </p>

                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                      Download a blank DepEd SF-1 template if you need one.
                    </p>
                  </div>

                  <button
                    type="button"
                    onClick={downloadTemplate}
                    className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-100 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-700"
                  >
                    Download Template
                  </button>
                </div>
              </div>

              <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <p className="text-xs font-semibold text-gray-700 dark:text-gray-300">
                  Required fields
                </p>

                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  Student ID, name, grade level, section, school year, contact number, and
                  Parent/Guardian Name.
                </p>

                <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">

                </p>
              </div>

              <div>
                <label className="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
                  SF-1 or Student File
                </label>

                <input
                  ref={fileInputRef}
                  type="file"
                  accept=".csv,.txt,.xlsx,.xls"
                  onChange={(event) => {
                    setUploadFile(event.target.files?.[0] || null);
                    setFormError("");
                    setUploadResult(null);
                  }}
                  className="block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm text-gray-700 file:mr-4 file:rounded-md file:border-0 file:bg-red-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-red-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:file:bg-red-950/40 dark:file:text-red-400"
                />

                <p className="mt-2 text-xs text-gray-400 dark:text-gray-500">
                  Supported: SF-1 XLS/XLSX and CSV. Maximum file size: 10 MB.
                </p>
              </div>

              {uploadResult && (
                <div className="space-y-3 rounded-xl border border-gray-200 p-5 dark:border-gray-700">
                  <p className="text-sm font-bold text-gray-900 dark:text-white">
                    Upload Summary
                  </p>

                  <div className="viola-stat-grid grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="rounded-lg bg-green-50 p-3 dark:bg-green-950/30">
                      <p className="text-xs text-green-700 dark:text-green-400">
                        Added
                      </p>

                      <p className="mt-1 text-xl font-bold text-green-800 dark:text-green-300">
                        {uploadResult.created_count}
                      </p>
                    </div>

                    <div className="rounded-lg bg-blue-50 p-3 dark:bg-blue-950/30">
                      <p className="text-xs text-blue-700 dark:text-blue-400">
                        Reused Identities
                      </p>

                      <p className="mt-1 text-xl font-bold text-blue-800 dark:text-blue-300">
                        {uploadResult.reused_count}
                      </p>
                    </div>

                    <div className="rounded-lg bg-gray-100 p-3 dark:bg-gray-800">
                      <p className="text-xs text-gray-600 dark:text-gray-400">
                        New Identities
                      </p>

                      <p className="mt-1 text-xl font-bold text-gray-800 dark:text-gray-200">
                        {uploadResult.new_identity_count}
                      </p>
                    </div>

                    <div className="rounded-lg bg-amber-50 p-3 dark:bg-amber-950/30">
                      <p className="text-xs text-amber-700 dark:text-amber-400">
                        Duplicates
                      </p>

                      <p className="mt-1 text-xl font-bold text-amber-800 dark:text-amber-300">
                        {uploadResult.duplicate_count}
                      </p>
                    </div>

                    <div className="rounded-lg bg-red-50 p-3 dark:bg-red-950/30">
                      <p className="text-xs text-red-700 dark:text-red-400">
                        Invalid
                      </p>

                      <p className="mt-1 text-xl font-bold text-red-800 dark:text-red-300">
                        {uploadResult.invalid_count}
                      </p>
                    </div>
                  </div>

                  {uploadResult.duplicates &&
                    uploadResult.duplicates.length > 0 && (
                      <div>
                        <p className="text-xs font-semibold text-gray-700 dark:text-gray-300">
                          Duplicate Student IDs
                        </p>

                        <div className="mt-2 max-h-28 overflow-y-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                          {uploadResult.duplicates.map((item) => (
                            <p key={`${item.row}-${item.student_id}`}>
                              Row {item.row}: {item.student_id}
                            </p>
                          ))}
                        </div>
                      </div>
                    )}

                  {uploadResult.invalid_rows &&
                    uploadResult.invalid_rows.length > 0 && (
                      <div>
                        <p className="text-xs font-semibold text-gray-700 dark:text-gray-300">
                          Invalid Rows
                        </p>

                        <div className="mt-2 max-h-36 overflow-y-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                          {uploadResult.invalid_rows.map((item) => (
                            <div
                              key={`${item.row}-${item.student_id}`}
                              className="mb-2 last:mb-0"
                            >
                              <p className="font-semibold text-gray-700 dark:text-gray-300">
                                Row {item.row}
                                {item.student_id ? ` — ${item.student_id}` : ""}
                              </p>

                              {item.errors.map((message, index) => (
                                <p key={index}>{message}</p>
                              ))}
                            </div>
                          ))}
                        </div>
                      </div>
                    )}
                </div>
              )}

              <div className="flex flex-col-reverse gap-3 border-t border-gray-200 pt-5 sm:flex-row sm:justify-end dark:border-gray-800">
                <button
                  type="button"
                  onClick={closeModals}
                  disabled={uploading}
                  className="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 disabled:opacity-50 sm:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                >
                  Close
                </button>

                <button
                  type="submit"
                  disabled={uploading || !uploadFile}
                  className="min-h-11 w-full rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                >
                  {uploading ? "Uploading..." : "Upload Students"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
