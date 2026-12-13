import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";

export type PdfReportParams = {
  period: string;
  gradeFilter: string;
  totalViolations: number;
  reported: number;
  underReview: number;
  resolved: number;
  closed: number;
  sortedViolationTypes: [string, number][];
  sortedGradeLevels: [string, number][];
  suggestedAssessments: number;
  interventionsCount: number;
  activeInterventions: number;
  scheduledInterventions: number;
  completedInterventions: number;
  parentContacts: number;
  filteredRecords: Array<{
    studentId: string;
    student: string;
    violation: string;
    grade: string;
    section: string;
    date: string;
    reportedBy: string;
    status: string;
  }>;
};

export function exportPdfReport(params: PdfReportParams): void {
  const doc = new jsPDF({
    orientation: "portrait",
    unit: "mm",
    format: "a4",
  });

  const primaryColor: [number, number, number] = [185, 28, 28]; // Red-700
  const textColor: [number, number, number] = [31, 41, 55]; // Gray-800
  const secondaryTextColor: [number, number, number] = [107, 114, 128]; // Gray-500

  // 1. Header Title & Branding
  doc.setFont("helvetica", "bold");
  doc.setFontSize(20);
  doc.setTextColor(...primaryColor);
  doc.text("VIOLA", 14, 18);

  doc.setFontSize(14);
  doc.setTextColor(...textColor);
  doc.text("Guidance & Monitoring Report", 14, 25);

  doc.setFont("helvetica", "normal");
  doc.setFontSize(9);
  doc.setTextColor(...secondaryTextColor);
  const now = new Date();
  const dateStr = now.toLocaleDateString("en-US", {
    year: "numeric",
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
  doc.text(`Generated: ${dateStr}`, 14, 30);

  // Top Divider line
  doc.setDrawColor(229, 231, 235);
  doc.setLineWidth(0.5);
  doc.line(14, 33, 196, 33);

  // 2. Active Filter Scope
  let currentY = 39;
  doc.setFont("helvetica", "bold");
  doc.setFontSize(10);
  doc.setTextColor(...textColor);
  doc.text("Report Parameters & Scope:", 14, currentY);

  doc.setFont("helvetica", "normal");
  doc.setFontSize(9);
  doc.setTextColor(55, 65, 81);
  const filterSummary = `Period: ${params.period}   |   Grade Filter: ${
    params.gradeFilter === "All" ? "All Grade Levels" : params.gradeFilter
  }`;
  doc.text(filterSummary, 14, currentY + 5);

  currentY += 13;

  // 3. Executive KPI Summary Table
  doc.setFont("helvetica", "bold");
  doc.setFontSize(11);
  doc.setTextColor(...primaryColor);
  doc.text("EXECUTIVE VIOLATION SUMMARY", 14, currentY);
  currentY += 3;

  autoTable(doc, {
    startY: currentY,
    head: [["Total Cases", "Reported (Pending)", "Under Review", "Resolved", "Closed"]],
    body: [
      [
        String(params.totalViolations),
        String(params.reported),
        String(params.underReview),
        String(params.resolved),
        String(params.closed),
      ],
    ],
    theme: "grid",
    headStyles: {
      fillColor: primaryColor,
      textColor: [255, 255, 255],
      fontStyle: "bold",
      halign: "center",
      fontSize: 9,
    },
    bodyStyles: {
      halign: "center",
      fontSize: 10,
      fontStyle: "bold",
      textColor: textColor,
    },
    margin: { left: 14, right: 14 },
  });

  currentY = (doc as any).lastAutoTable.finalY + 8;

  // 4. Secondary Summaries (Assessments & Interventions)
  autoTable(doc, {
    startY: currentY,
    head: [
      [
        "Category",
        "Total",
        "Active",
        "Scheduled",
        "Completed",
        "Parent Conference",
      ],
    ],
    body: [
      [
        "Interventions",
        String(params.interventionsCount),
        String(params.activeInterventions),
        String(params.scheduledInterventions),
        String(params.completedInterventions),
        String(params.parentContacts),
      ],
      [
        "Assessment Suggestions",
        String(params.suggestedAssessments),
        "—",
        "—",
        "—",
        "—",
      ],
    ],
    theme: "plain",
    headStyles: {
      fillColor: [243, 244, 246],
      textColor: textColor,
      fontStyle: "bold",
      fontSize: 8,
    },
    bodyStyles: {
      fontSize: 8,
      textColor: textColor,
    },
    margin: { left: 14, right: 14 },
  });

  currentY = (doc as any).lastAutoTable.finalY + 8;

  // 5. Categorical Breakdown (Violations by Type & Grade)
  doc.setFont("helvetica", "bold");
  doc.setFontSize(11);
  doc.setTextColor(...primaryColor);
  doc.text("CATEGORICAL BREAKDOWN", 14, currentY);
  currentY += 3;

  const violationTypeRows =
    params.sortedViolationTypes.length > 0
      ? params.sortedViolationTypes.map(([type, count]) => [
          type,
          String(count),
          `${Math.round(
            (count / Math.max(params.totalViolations, 1)) * 100,
          )}%`,
        ])
      : [["No violation records", "0", "0%"]];

  autoTable(doc, {
    startY: currentY,
    head: [["Violation Type", "Count", "Percentage"]],
    body: violationTypeRows,
    theme: "striped",
    headStyles: {
      fillColor: [55, 65, 81],
      textColor: [255, 255, 255],
      fontStyle: "bold",
      fontSize: 8.5,
    },
    bodyStyles: {
      fontSize: 8.5,
    },
    margin: { left: 14, right: 14 },
  });

  currentY = (doc as any).lastAutoTable.finalY + 10;

  const gradeLevelRows =
    params.sortedGradeLevels.length > 0
      ? params.sortedGradeLevels.map(([grade, count]) => [
          grade,
          String(count),
          `${Math.round((count / Math.max(params.totalViolations, 1)) * 100)}%`,
        ])
      : [["No violation records", "0", "0%"]];

  autoTable(doc, {
    startY: currentY,
    head: [["Grade Level", "Count", "Percentage"]],
    body: gradeLevelRows,
    theme: "striped",
    headStyles: {
      fillColor: [55, 65, 81],
      textColor: [255, 255, 255],
      fontStyle: "bold",
      fontSize: 8.5,
    },
    bodyStyles: {
      fontSize: 8.5,
    },
    margin: { left: 14, right: 14 },
  });

  currentY = (doc as any).lastAutoTable.finalY + 10;

  if (currentY > 230) {
    doc.addPage();
    currentY = 18;
  }

  // 6. Detailed Filtered Violation Records Log
  doc.setFont("helvetica", "bold");
  doc.setFontSize(11);
  doc.setTextColor(...primaryColor);
  doc.text("FILTERED VIOLATION RECORDS LOG", 14, currentY);
  currentY += 3;

  const recordsRows =
    params.filteredRecords.length > 0
      ? params.filteredRecords.map((rec) => [
          rec.studentId || "—",
          rec.student,
          rec.violation,
          rec.grade ? `${rec.grade} - ${rec.section}` : "—",
          rec.date || "—",
          rec.reportedBy,
          rec.status,
        ])
      : [["—", "No matching records found", "—", "—", "—", "—", "—"]];

  autoTable(doc, {
    startY: currentY,
    head: [
      [
        "Student ID",
        "Student Name",
        "Violation",
        "Grade / Sec",
        "Date",
        "Reported By",
        "Status",
      ],
    ],
    body: recordsRows,
    theme: "grid",
    headStyles: {
      fillColor: primaryColor,
      textColor: [255, 255, 255],
      fontStyle: "bold",
      fontSize: 8,
    },
    bodyStyles: {
      fontSize: 8,
      textColor: textColor,
    },
    alternateRowStyles: {
      fillColor: [249, 250, 251],
    },
    margin: { left: 14, right: 14 },
  });

  // Footer page numbering
  const totalPages = (doc as any).internal.getNumberOfPages();
  for (let i = 1; i <= totalPages; i++) {
    doc.setPage(i);
    doc.setFont("helvetica", "normal");
    doc.setFontSize(8);
    doc.setTextColor(156, 163, 175);
    doc.text(
      `Page ${i} of ${totalPages}  •  VIOLA Guidance System Report`,
      196 / 2,
      287,
      { align: "center" },
    );
  }

  const dateTag = now.toISOString().split("T")[0];
  doc.save(`VIOLA_Report_${dateTag}.pdf`);
}
