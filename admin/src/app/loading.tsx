import { Pill } from "lucide-react";

export default function LoadingPage() {
  return (
    <div className="min-h-screen bg-background flex items-center justify-center">
      <div className="flex flex-col items-center gap-4">
        <div className="w-12 h-12 rounded-xl bg-primary flex items-center justify-center animate-pulse">
          <Pill className="h-6 w-6 text-white" />
        </div>
        <div className="flex items-center gap-2">
          <div className="w-2 h-2 rounded-full bg-accent animate-bounce [animation-delay:-0.3s]" />
          <div className="w-2 h-2 rounded-full bg-accent animate-bounce [animation-delay:-0.15s]" />
          <div className="w-2 h-2 rounded-full bg-accent animate-bounce" />
        </div>
        <p className="text-sm text-muted-foreground">Loading PharmaLy...</p>
      </div>
    </div>
  );
}
