"use client";

import { useEffect, useRef, useState } from "react";
import { Camera, Loader2, Upload } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/**
 * Optional "Add a photo" step shown while stock is received for a medicine that has no photo. It works with a phone camera (a file input with the
 * camera capture attribute) and with a normal file. It uses the same upload checks and resizing as every other photo and NEVER blocks receiving: a
 * problem only shows a message. Photos must be taken by the shop or supplied with permission; nothing is downloaded from the web.
 */
export default function PhotoStep({ medicineId, name }: { medicineId: number; name: string }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canUpload = hasRole("Admin", "Manager");
  const [state, setState] = useState<"loading" | "none" | "has">("loading");
  const [busy, setBusy] = useState(false);
  const camera = useRef<HTMLInputElement>(null);
  const file = useRef<HTMLInputElement>(null);

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      if (!canUpload) return;
      setState("loading");
      api.get<{ image: unknown | null }>(`/api/medicines/${medicineId}/image`).then((r) => alive && setState(r.image ? "has" : "none")).catch(() => alive && setState("has"));   // on a problem: say nothing
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [medicineId, canUpload]);

  async function upload(f: File | undefined) {
    if (!f) return;
    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("file", f);
      fd.append("alt_en", name);
      await api.post(`/api/medicines/${medicineId}/image`, fd);
      toast.success(t("Photo saved"));
      setState("has");
    } catch (e) {
      toast.error(`${describeError(e).message} (${t("receiving is not affected")})`);
    } finally {
      setBusy(false);
      if (camera.current) camera.current.value = "";
      if (file.current) file.current.value = "";
    }
  }

  if (!canUpload || state !== "none") return null;

  return (
    <div className="rounded-lg border border-dashed border-border p-3 space-y-2" data-testid="photo-step">
      <p className="text-sm font-medium">{t("This medicine has no photo. Add one? (optional)")}</p>
      <p className="text-[11px] text-muted-foreground">{t("Only a photo taken by the shop, or one supplied with permission. The online store draws a picture for the dosage form until there is one.")}</p>
      <div className="flex flex-wrap gap-2">
        <input ref={camera} type="file" accept="image/*" capture="environment" className="hidden" aria-label={t("Take a photo")} data-testid="photo-step-camera" onChange={(e) => upload(e.target.files?.[0])} />
        <input ref={file} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label={t("Choose a photo file")} data-testid="photo-step-file" onChange={(e) => upload(e.target.files?.[0])} />
        <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => camera.current?.click()}>
          {busy ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Camera className="h-4 w-4 mr-1" />}
          {t("Take a photo")}
        </Button>
        <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => file.current?.click()}>
          <Upload className="h-4 w-4 mr-1" />
          {t("Choose a file")}
        </Button>
      </div>
    </div>
  );
}
