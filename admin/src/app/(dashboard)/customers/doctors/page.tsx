"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { Doctor } from "@/lib/api";

export default function DoctorsPage() {
  return (
    <SimpleCrudPage<Doctor & Record<string, unknown>>
      title="Doctors"
      description="Prescribing doctors. Controlled medicines can only be sold against a doctor with a registration number"
      singular="Doctor"
      plural="Doctors"
      endpoint="/api/doctors"
      searchPlaceholder="Search by name, registration no or speciality..."
      columns={[
        { header: "Doctor", render: (d) => <span className="font-medium">{d.name}</span> },
        { header: "Registration no", render: (d) => <span className="font-mono text-xs">{d.registration_no}</span> },
        { header: "Speciality", className: "hidden md:table-cell", render: (d) => d.speciality || "-" },
        { header: "Phone", className: "hidden md:table-cell", render: (d) => d.phone || "-" },
      ]}
      fields={[
        { name: "name", label: "Doctor Name", required: true, placeholder: "e.g. Dr. Rahman", wide: true },
        { name: "registration_no", label: "Registration No (BMDC)", required: true, placeholder: "e.g. A-12345" },
        { name: "speciality", label: "Speciality", placeholder: "e.g. Medicine" },
        { name: "phone", label: "Phone", type: "tel", placeholder: "01712345678", wide: true },
      ]}
    />
  );
}
