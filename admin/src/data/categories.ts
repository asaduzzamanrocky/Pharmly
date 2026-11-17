import type { MedicineCategory } from "@/types";

export const categories: MedicineCategory[] = [
  {
    id: "cat-001",
    name: "Antibiotics",
    description: "Medications used to treat bacterial infections",
    icon: "Pill",
    medicineCount: 5,
  },
  {
    id: "cat-002",
    name: "Analgesics & Pain Relief",
    description: "Pain relievers and anti-inflammatory medications",
    icon: "HeartPulse",
    medicineCount: 5,
  },
  {
    id: "cat-003",
    name: "Antihistamines",
    description: "Allergy relief and antihistamine medications",
    icon: "Shield",
    medicineCount: 4,
  },
  {
    id: "cat-004",
    name: "Cardiovascular",
    description: "Heart and blood pressure medications",
    icon: "Heart",
    medicineCount: 4,
  },
  {
    id: "cat-005",
    name: "Diabetes Care",
    description: "Medications for diabetes management",
    icon: "Droplet",
    medicineCount: 3,
  },
  {
    id: "cat-006",
    name: "Respiratory",
    description: "Asthma, COPD, and respiratory medications",
    icon: "Wind",
    medicineCount: 4,
  },
  {
    id: "cat-007",
    name: "Dermatology",
    description: "Skin care and dermatological treatments",
    icon: "Sparkles",
    medicineCount: 3,
  },
  {
    id: "cat-008",
    name: "Vitamins & Supplements",
    description: "Vitamins, minerals, and dietary supplements",
    icon: "Leaf",
    medicineCount: 5,
  },
];
