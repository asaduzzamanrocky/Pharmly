"use client";

import { useEffect, useState } from "react";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";

interface Desc {
  status: "none" | "draft" | "reviewed";
  description: null | {
    generic: string;
    notice: string | null;
    sections: { key: string; title: string; html: string }[];
    components: { generic: string; sections: { key: string; title: string; html: string }[] }[];
  };
}

/** The reviewed drug-reference text of a medicine's generic, for the pharmacist at the counter. A draft is never shown: only its state. */
export default function DescriptionDialog({ medicine, onClose }: { medicine: { id: number; name: string; strength: string } | null; onClose: () => void }) {
  const { t } = useLang();
  const [d, setD] = useState<Desc | null>(null);

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      setD(null);
      if (medicine) api.get<Desc>(`/api/pos/medicines/${medicine.id}/monograph`).then((r) => alive && setD(r)).catch(() => alive && setD({ status: "none", description: null }));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [medicine]);

  const block = (sections: { key: string; title: string; html: string }[]) =>
    sections.map((s) => (
      <section key={s.key} className="space-y-1">
        <h3 className="font-semibold text-sm">{t(s.title)}</h3>
        <div className="content-page text-sm" dangerouslySetInnerHTML={{ __html: s.html }} />
      </section>
    ));

  return (
    <Dialog open={!!medicine} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-2xl max-h-[85vh] overflow-y-auto" data-testid="pos-description">
        <DialogHeader>
          <DialogTitle>{medicine?.name} {medicine?.strength}</DialogTitle>
          <DialogDescription>{t("General information about the generic. Not a substitute for the pharmacist's own judgement.")}</DialogDescription>
        </DialogHeader>
        {!d && <p className="text-sm text-muted-foreground">{t("Loading...")}</p>}
        {d && d.status !== "reviewed" && (
          <p className="text-sm text-muted-foreground" data-testid="pos-description-none">
            {d.status === "draft" ? t("A text exists for this generic but it has not been reviewed yet, so it is not shown.") : t("There is no description for this generic yet.")}
          </p>
        )}
        {d?.description && (
          <div className="space-y-4">
            {d.description.notice && <p className="text-xs rounded-md border border-warning/40 bg-warning/10 p-2">{d.description.notice}</p>}
            {block(d.description.sections)}
            {d.description.components.map((c) => (
              <div key={c.generic} className="space-y-3 border-t border-border pt-3">
                <h2 className="font-bold">{c.generic}</h2>
                {block(c.sections)}
              </div>
            ))}
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
