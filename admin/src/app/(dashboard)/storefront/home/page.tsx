"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { ChevronDown, ChevronUp, Copy, GripVertical, Loader2, Plus, Save, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import DraftBar from "@/components/storefront/DraftBar";
import SectionForm from "@/components/storefront/SectionForm";
import SectionPreview from "@/components/storefront/SectionPreview";
import { useLang } from "@/lib/i18n";
import { blankSettings, useStorefrontDraft, type Section } from "@/lib/storefront";

/** These can be on the home page only once. */
const ONCE = ["hero", "announcement", "request_banner", "delivery_strip", "contact_hours", "callouts", "form_tiles"];

interface Item {
  key: string;
  section: Section;
}

export default function HomeEditor() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const { draft, reload, save, saving } = useStorefrontDraft();
  const [items, setItems] = useState<Item[]>([]);
  const [open, setOpen] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const counter = useRef(0);
  const dragFrom = useRef<number | null>(null);
  const [adding, setAdding] = useState("");

  const nextKey = () => `s${++counter.current}`;

  // (re)load the list from the server's draft; the server's cleaned values replace whatever was typed after a save
  useEffect(() => {
    const id = setTimeout(() => {
      if (draft) setItems(draft.sections.map((section) => ({ key: nextKey(), section })));
    }, 0);
    return () => clearTimeout(id);
  }, [draft]);

  const labels = useMemo(() => Object.fromEntries((draft?.section_types ?? []).map((s) => [s.type, s.label])), [draft]);
  const plain = (list: Item[]) => JSON.stringify(list.map((i) => ({ type: i.section.type, enabled: i.section.enabled, settings: i.section.settings })));
  const dirty = !!draft && plain(items) !== JSON.stringify(draft.sections.map((s) => ({ type: s.type, enabled: s.enabled, settings: s.settings })));

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can edit the storefront.")}</p>;
  if (!draft) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const update = (key: string, patch: Partial<Section>) => setItems((list) => list.map((i) => (i.key === key ? { ...i, section: { ...i.section, ...patch } } : i)));
  const move = (from: number, to: number) => {
    if (to < 0 || to >= items.length || from === to) return;
    setItems((list) => {
      const next = [...list];
      const [x] = next.splice(from, 1);
      next.splice(to, 0, x);
      return next;
    });
  };
  const add = (type: string) => {
    if (!type) return;
    const key = nextKey();
    setItems((list) => [...list, { key, section: { type, enabled: true, settings: blankSettings(type) } }]);
    setOpen(key);
    setAdding("");
  };
  const duplicate = (i: number) => {
    const key = nextKey();
    setItems((list) => {
      const next = [...list];
      next.splice(i + 1, 0, { key, section: JSON.parse(JSON.stringify(list[i].section)) });
      return next;
    });
    setOpen(key);
  };
  const remove = (key: string) => {
    if (!window.confirm(t("Delete this section from the draft?"))) return;
    setItems((list) => list.filter((i) => i.key !== key));
  };

  async function saveDraft() {
    const res = await save({ sections: items.map((i) => ({ type: i.section.type, enabled: i.section.enabled, settings: i.section.settings })) });
    setErrors(res ?? {});
    if (res) {
      // open the first section with a problem
      const first = Object.keys(res).map((k) => /^sections\.(\d+)\./.exec(k)?.[1]).find((x) => x !== undefined);
      if (first !== undefined && items[Number(first)]) setOpen(items[Number(first)].key);
    }
  }

  const available = draft.section_types.filter((s) => !ONCE.includes(s.type) || !items.some((i) => i.section.type === s.type));

  return (
    <div className="max-w-4xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Home page")}</h1>
        <p className="text-sm text-muted-foreground">{t("The sections of the storefront home page, from top to bottom. Drag a section by its handle, or use the arrows. Nothing is public until you Publish.")}</p>
      </div>
      <DraftBar draft={draft} reload={reload} dirty={dirty} />

      {Object.keys(errors).length > 0 && <div className="rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm" role="alert" data-testid="home-errors">{t("Some fields need attention. The sections with a problem are open below.")}</div>}

      <ul className="space-y-3" data-testid="section-list">
        {items.map((it, i) => {
          const isOpen = open === it.key;
          return (
            <li
              key={it.key}
              className={`bg-card rounded-xl border ${it.section.enabled ? "border-border" : "border-dashed border-border opacity-70"}`}
              data-testid={`section-${it.section.type}`}
              data-position={i}
              draggable
              onDragStart={() => (dragFrom.current = i)}
              onDragOver={(e) => e.preventDefault()}
              onDrop={() => {
                if (dragFrom.current !== null) move(dragFrom.current, i);
                dragFrom.current = null;
              }}
            >
              <div className="flex flex-wrap items-center gap-2 px-3 py-2">
                <GripVertical className="h-4 w-4 text-muted-foreground cursor-grab" aria-hidden />
                <button type="button" className="flex-1 text-left font-semibold" onClick={() => setOpen(isOpen ? null : it.key)} aria-expanded={isOpen}>
                  {i + 1}. {t(labels[it.section.type] ?? it.section.type)}
                  {!it.section.enabled && <span className="ml-2 text-xs font-normal text-muted-foreground">({t("hidden")})</span>}
                </button>
                <label className="flex items-center gap-1 text-xs">
                  <input type="checkbox" checked={it.section.enabled} onChange={(e) => update(it.key, { enabled: e.target.checked })} aria-label={`${t("Show")} ${t(labels[it.section.type] ?? it.section.type)}`} />
                  {t("Show")}
                </label>
                <Button type="button" size="sm" variant="ghost" disabled={i === 0} aria-label={t("Move up")} data-testid="move-up" onClick={() => move(i, i - 1)}><ChevronUp className="h-4 w-4" /></Button>
                <Button type="button" size="sm" variant="ghost" disabled={i === items.length - 1} aria-label={t("Move down")} data-testid="move-down" onClick={() => move(i, i + 1)}><ChevronDown className="h-4 w-4" /></Button>
                <Button type="button" size="sm" variant="ghost" disabled={ONCE.includes(it.section.type)} aria-label={t("Duplicate")} onClick={() => duplicate(i)}><Copy className="h-4 w-4" /></Button>
                <Button type="button" size="sm" variant="ghost" aria-label={t("Delete")} onClick={() => remove(it.key)}><Trash2 className="h-4 w-4" /></Button>
              </div>
              <div className="px-3 pb-3"><SectionPreview type={it.section.type} settings={it.section.settings} theme={draft.theme} /></div>
              {isOpen && (
                <div className="border-t border-border px-4 py-4">
                  <SectionForm type={it.section.type} settings={it.section.settings} onChange={(settings) => update(it.key, { settings })} errors={errors} path={`sections.${i}.settings`} icons={draft.icons} />
                </div>
              )}
            </li>
          );
        })}
        {items.length === 0 && <li className="text-sm text-muted-foreground">{t("No sections yet. Add one below.")}</li>}
      </ul>

      <div className="flex flex-wrap items-center gap-3">
        <select className="rounded-md border border-border bg-background px-3 py-2 text-sm" value={adding} onChange={(e) => add(e.target.value)} aria-label={t("Add a section")} data-testid="add-section">
          <option value="">{t("Add a section...")}</option>
          {available.map((s) => <option key={s.type} value={s.type}>{t(s.label)}</option>)}
        </select>
        <Button type="button" onClick={saveDraft} disabled={saving || !dirty} data-testid="save-draft">
          {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
          {t("Save draft")}
        </Button>
        <span className="text-xs text-muted-foreground inline-flex items-center gap-1"><Plus className="h-3 w-3" />{t("Hero, announcement, request banner, delivery strip and contact can be added once.")}</span>
      </div>
    </div>
  );
}
