import { Suspense } from "react";
import VerifyForm from "@/components/VerifyForm";

export const metadata = { title: "Verify your phone" };

export default function VerifyPage() {
  return (
    <Suspense>
      <VerifyForm />
    </Suspense>
  );
}
