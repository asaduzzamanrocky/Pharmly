import AppLayout from "@/components/layout/AppLayout";
import { LangProvider } from "@/lib/i18n";
import AuthProvider from "@/components/providers/AuthProvider";

export default function DashboardLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <AuthProvider>
      <LangProvider>
        <AppLayout>{children}</AppLayout>
      </LangProvider>
    </AuthProvider>
  );
}
