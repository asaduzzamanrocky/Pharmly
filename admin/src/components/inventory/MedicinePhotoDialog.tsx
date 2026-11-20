"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2, Save, Trash2, Upload } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface Photo {
  url: string;
  width: number;
  height: number;
  alt_en: string;
  alt_bn: string;
  widths: number[];
}

/** The photo of one medicine (Admin and Manager): upload or replace, alt text in English and Bangla, remove. */
export default function MedicinePhotoDialog({ medicine, onClose }: { medicine: { id: number; name: string; strength?: string | null } | null; onClose: () => void }) {
  const { t } = useLang();
  const [photo, setPhoto] = useState<Photo | null>(null);
  const [alt, setAlt] = useState({ alt_en: "", alt_bn: "" });
  const [busy, setBusy] = useState<"upload" | "alt" | "remove" | null>(null);
  const [error, setError] = useState<string | null>(null);
  const input = useRef<HTMLInputElement>(null);
  const id = medicine?.id;

  useEffect(() => {
    if (!id) return;
    let alive = true;
    // started after the dialog is drawn (state is not set synchronously inside the effect)
    const timer = setTimeout(() => {
      setPhoto(null);
      setError(null);
      api.get<{ image: Photo | null }>(`/api/medicines/${id}/image`).then((d) => {
        if (!alive) return;
        setPhoto(d.image);
        setAlt({ alt_en: d.image?.alt_en ?? "", alt_bn: d.image?.alt_bn ?? "" });
      }).catch((e) => toast.error(describeError(e).message));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(timer);
    };
  }, [id]);

  async function upload(file: File | undefined) {
    if (!file || !id) return;
    setBusy("upload");
    setError(null);
    try {
      const fd = new FormData();
      fd.append("file", file);
      if (alt.alt_en) fd.append("alt_en", alt.alt_en);
      if (alt.alt_bn) fd.append("alt_bn", alt.alt_bn);
      const d = await api.post<{ image: Photo }>(`/api/medicines/${id}/image`, fd);
      setPhoto(d.image);
      toast.success(t("Photo saved"));
    } catch (e) {
      const d = describeError(e);
      setError(d.fields.file ?? d.message);
    } finally {
      setBusy(null);
      if (input.current) input.current.value = "";
    }
  }

  async function saveAlt() {
    if (!id) return;
    setBusy("alt");
    try {
      const d = await api.put<{ image: Photo }>(`/api/medicines/${id}/image`, alt);
      setPhoto(d.image);
      toast.success(t("Alt text saved"));
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  async function remove() {
    if (!id || !window.confirm(t("Remove this photo? The online store will show the drawing for the dosage form instead."))) return;
    setBusy("remove");
    try {
      await api.delete(`/api/medicines/${id}/image`);
      setPhoto(null);
      setAlt({ alt_en: "", alt_bn: "" });
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  return (
    <Dialog open={!!medicine} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>{t("Photo")}: {medicine?.name} {medicine?.strength}</DialogTitle>
          <DialogDescription>{t("PNG, JPEG or WebP, up to 5 MB, at least 100 pixels. It is checked, resized to several widths and stored safely. Without a photo the online store shows a drawing for the dosage form.")}</DialogDescription>
        </DialogHeader>

        <div className="flex items-center gap-4">
          <div className="h-28 w-36 rounded-lg border border-border bg-white flex items-center justify-center overflow-hidden" data-testid="photo-preview">
            {photo ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={photo.url} alt={photo.alt_en || medicine?.name} className="max-h-28 max-w-36 object-contain" />
            ) : (
              <span className="text-xs text-muted-foreground">{t("No photo")}</span>
            )}
          </div>
          <div className="space-y-2">
            <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label={t("Photo file")} data-testid="photo-file" onChange={(e) => upload(e.target.files?.[0])} />
            <Button type="button" variant="outline" disabled={busy !== null} onClick={() => input.current?.click()}>
              {busy === "upload" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Upload className="h-4 w-4 mr-1" />}
              {photo ? t("Replace photo") : t("Upload photo")}
            </Button>
            {photo && (
              <Button type="button" variant="ghost" disabled={busy !== null} onClick={remove}>
                <Trash2 className="h-4 w-4 mr-1" /> {t("Remove")}
              </Button>
            )}
          </div>
        </div>
        <FieldError message={error ?? undefined} />

        <div className="space-y-3">
          <div className="space-y-1">
            <Label htmlFor="alt-en">{t("Alt text (English)")}</Label>
            <Input id="alt-en" value={alt.alt_en} placeholder={`${medicine?.name ?? ""} ${medicine?.strength ?? ""}`.trim()} onChange={(e) => setAlt((a) => ({ ...a, alt_en: e.target.value }))} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="alt-bn">{t("Alt text (Bangla)")}</Label>
            <Input id="alt-bn" value={alt.alt_bn} onChange={(e) => setAlt((a) => ({ ...a, alt_bn: e.target.value }))} />
          </div>
          <p className="text-[11px] text-muted-foreground">{t("Alt text describes the picture for screen readers and search engines. Left empty, the medicine name and strength are used.")}</p>
          {photo && (
            <Button type="button" disabled={busy !== null} onClick={saveAlt}>
              {busy === "alt" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Save className="h-4 w-4 mr-1" />} {t("Save alt text")}
            </Button>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
