import { Suspense } from "react";
import AuthForm from "@/components/AuthForm";

export const metadata = { title: "Log in" };

export default function LoginPage() {
  return (
    // tall enough to keep the footer below the screen while the form loads (the checkout sends visitors here), so nothing jumps
    <div className="min-h-[75vh]">
      <Suspense>
        <AuthForm mode="login" />
      </Suspense>
    </div>
  );
}
