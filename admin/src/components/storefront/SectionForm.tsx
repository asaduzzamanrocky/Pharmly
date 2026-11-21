"use client";

import { useEffect, useState } from "react";
import { Plus, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { blankSettings, type Settings } from "@/lib/storefront";
import { ImageField, LinkField, MedicinePicker, TextPair, type Errors } from "@/components/storefront/fields";

interface Named {
  id: number;
  name: string;
}

const SOURCES: [string, string][] = [
  ["manual", "Medicines I pick"],
  ["newest", "Newest in stock"],
  ["most_requested", "Most requested"],
  ["category", "A category"],
  ["brand", "A brand"],
];

function useNamed(url: string): Named[] {
  const [rows, setRows] = useState<Named[]>([]);
  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      api.get<Named[]>(url, { all: 1 }).then((r) => alive && setRows(Array.isArray(r) ? r : [])).catch(() => {});
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [url]);
  return rows;
}

const select = "rounded-md border border-border bg-background px-3 py-2 text-sm w-full";

/** A list of rows (slides, items, tiles) with add, remove and up / down. */
function ListEditor({ items, onChange, max, min = 1, addLabel, blank, render, testId }: {
  items: Settings[];
  onChange: (items: Settings[]) => void;
  max: number;
  min?: number;
  addLabel: string;
  blank: () => Settings;
  render: (item: Settings, patch: (p: Settings) => void, i: number) => React.ReactNode;
  testId?: string;
}) {
  const { t } = useLang();
  const move = (i: number, d: number) => {
    const next = [...items];
    [next[i], next[i + d]] = [next[i + d], next[i]];
    onChange(next);
  };
  return (
    <div className="space-y-3" data-testid={testId}>
      {items.map((item, i) => (
        <div key={i} className="rounded-lg border border-border p-3 space-y-3">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold text-muted-foreground">#{i + 1}</span>
            <span className="flex gap-1">
              <Button type="button" size="sm" variant="ghost" disabled={i === 0} aria-label={t("Move up")} onClick={() => move(i, -1)}>↑</Button>
              <Button type="button" size="sm" variant="ghost" disabled={i === items.length - 1} aria-label={t("Move down")} onClick={() => move(i, 1)}>↓</Button>
              <Button type="button" size="sm" variant="ghost" disabled={items.length <= min} aria-label={t("Remove")} onClick={() => onChange(items.filter((_, j) => j !== i))}><Trash2 className="h-4 w-4" /></Button>
            </span>
          </div>
          {render(item, (p) => onChange(items.map((x, j) => (j === i ? { ...x, ...p } : x))), i)}
        </div>
      ))}
      {items.length < max && (
        <Button type="button" variant="outline" size="sm" onClick={() => onChange([...items, blank()])}>
          <Plus className="h-4 w-4 mr-1" />
          {t(addLabel)}
        </Button>
      )}
    </div>
  );
}

/** The form of one section. Fields are fixed per type; there is no HTML, script or style field anywhere. */
export default function SectionForm({ type, settings, onChange, errors, path, icons }: { type: string; settings: Settings; onChange: (s: Settings) => void; errors: Errors; path: string; icons: string[] }) {
  const { t } = useLang();
  const categories = useNamed("/api/categories");
  const brands = useNamed("/api/brands");
  const set = (p: Settings) => onChange({ ...settings, ...p });
  const err = (field: string) => errors[`${path}.${field}`];

  switch (type) {
    case "hero":
      return (
        <ListEditor
          testId="hero-slides" items={settings.slides ?? []} max={5} addLabel="Add a slide" onChange={(slides) => set({ slides })}
          blank={() => blankSettings("hero").slides[0]}
          render={(s, patch, i) => (
            <>
              <TextPair label="Headline" value={s} name="title" onChange={patch} errors={errors} path={`${path}.slides.${i}`} testId={i === 0 ? "hero-title" : undefined} />
              <TextPair label="Sub text" value={s} name="subtext" onChange={patch} errors={errors} path={`${path}.slides.${i}`} />
              <TextPair label="Button text" value={s} name="button" onChange={patch} errors={errors} path={`${path}.slides.${i}`} />
              <LinkField label="Button link" value={s.link} onChange={(link) => patch({ link })} error={errors[`${path}.slides.${i}.link`]} path={`${path}.slides.${i}.link`} />
              <ImageField label="Picture" value={s.image} onChange={(image) => patch({ image })} error={errors[`${path}.slides.${i}.image`]} testId={`hero-image-${i}`} />
            </>
          )}
        />
      );
    case "announcement":
      return (
        <div className="space-y-3">
          <TextPair label="Text" value={settings} name="text" onChange={set} errors={errors} path={path} />
          <LinkField label="Link (optional)" value={settings.link} onChange={(link) => set({ link })} error={err("link")} path={`${path}.link`} />
          <div className="grid sm:grid-cols-2 gap-3">
            <div className="space-y-1"><Label>{t("Show from (optional)")}</Label><Input type="date" value={settings.start_date ?? ""} onChange={(e) => set({ start_date: e.target.value })} /><FieldError message={err("start_date")} /></div>
            <div className="space-y-1"><Label>{t("Show until (optional)")}</Label><Input type="date" value={settings.end_date ?? ""} onChange={(e) => set({ end_date: e.target.value })} /><FieldError message={err("end_date")} /></div>
          </div>
        </div>
      );
    case "trust_strip":
      return (
        <ListEditor
          items={settings.items ?? []} max={4} addLabel="Add an item" onChange={(items) => set({ items })}
          blank={() => blankSettings("trust_strip").items[0]}
          render={(s, patch, i) => (
            <>
              <div className="space-y-1">
                <Label>{t("Icon")}</Label>
                <select className={select} value={s.icon} onChange={(e) => patch({ icon: e.target.value })} aria-label={t("Icon")}>
                  {icons.map((ic) => <option key={ic} value={ic}>{ic}</option>)}
                </select>
                <FieldError message={errors[`${path}.items.${i}.icon`]} />
              </div>
              <TextPair label="Title" value={s} name="title" onChange={patch} errors={errors} path={`${path}.items.${i}`} />
              <TextPair label="Text" value={s} name="text" onChange={patch} errors={errors} path={`${path}.items.${i}`} />
            </>
          )}
        />
      );
    case "category_tiles":
      return (
        <div className="space-y-3">
          <TextPair label="Title (optional)" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <ListEditor
            items={settings.tiles ?? []} max={12} addLabel="Add a category" onChange={(tiles) => set({ tiles })}
            blank={() => ({ category_id: null, image: null })}
            render={(tile, patch, i) => (
              <>
                <div className="space-y-1">
                  <Label>{t("Category")}</Label>
                  <select className={select} value={tile.category_id ?? ""} onChange={(e) => patch({ category_id: e.target.value ? Number(e.target.value) : null })} aria-label={t("Category")}>
                    <option value="">{t("Choose...")}</option>
                    {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                  </select>
                  <FieldError message={errors[`${path}.tiles.${i}.category_id`]} />
                </div>
                <ImageField label="Picture (optional)" value={tile.image} onChange={(image) => patch({ image })} error={errors[`${path}.tiles.${i}.image`]} />
              </>
            )}
          />
          <FieldError message={err("tiles")} />
        </div>
      );
    case "medicine_row":
      return (
        <div className="space-y-3">
          <TextPair label="Title" value={settings} name="title" onChange={set} errors={errors} path={path} testId="row-title" />
          <div className="grid sm:grid-cols-2 gap-3">
            <div className="space-y-1">
              <Label>{t("Medicines come from")}</Label>
              <select className={select} value={settings.source} data-testid="row-source" onChange={(e) => set({ source: e.target.value })} aria-label={t("Medicines come from")}>
                {SOURCES.map(([v, l]) => <option key={v} value={v}>{t(l)}</option>)}
              </select>
              <FieldError message={err("source")} />
            </div>
            <div className="space-y-1">
              <Label>{t("How many (1 to 24)")}</Label>
              <Input type="number" min={1} max={24} value={settings.limit ?? 8} onChange={(e) => set({ limit: Number(e.target.value) })} />
              <FieldError message={err("limit")} />
            </div>
          </div>
          {settings.source === "manual" && <MedicinePicker ids={settings.medicine_ids ?? []} onChange={(medicine_ids) => set({ medicine_ids })} error={err("medicine_ids")} />}
          {settings.source === "category" && (
            <div className="space-y-1">
              <Label>{t("Category")}</Label>
              <select className={select} value={settings.category_id ?? ""} onChange={(e) => set({ category_id: e.target.value ? Number(e.target.value) : null })} aria-label={t("Category")}>
                <option value="">{t("Choose...")}</option>
                {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <FieldError message={err("category_id")} />
            </div>
          )}
          {settings.source === "brand" && (
            <div className="space-y-1">
              <Label>{t("Brand")}</Label>
              <select className={select} value={settings.brand_id ?? ""} onChange={(e) => set({ brand_id: e.target.value ? Number(e.target.value) : null })} aria-label={t("Brand")}>
                <option value="">{t("Choose...")}</option>
                {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
              <FieldError message={err("brand_id")} />
            </div>
          )}
          <p className="text-[11px] text-muted-foreground">{t("Only medicines that are active, not controlled and not held for review are ever shown. A medicine that becomes controlled later disappears by itself.")}</p>
        </div>
      );
    case "request_banner":
      return (
        <div className="space-y-3">
          <TextPair label="Title" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <TextPair label="Text" value={settings} name="text" onChange={set} errors={errors} path={path} />
          <TextPair label="Button text" value={settings} name="button" onChange={set} errors={errors} path={path} />
          <p className="text-[11px] text-muted-foreground">{t("The button always opens the medicine request page.")}</p>
        </div>
      );
    case "delivery_strip":
      return (
        <div className="space-y-3">
          <TextPair label="Text" value={settings} name="text" onChange={set} errors={errors} path={path} />
          <p className="text-[11px] text-muted-foreground">{t("The strip links to the delivery information page.")}</p>
        </div>
      );
    case "text_block":
      return (
        <div className="space-y-3">
          <TextPair label="Title (optional)" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <TextPair label="Text" value={settings} name="body" rich onChange={set} errors={errors} path={path} />
        </div>
      );
    case "contact_hours":
      return (
        <div className="space-y-3">
          <TextPair label="Title (optional)" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <p className="text-[11px] text-muted-foreground">{t("Phone, WhatsApp, address and opening hours come from Settings > Shop identity.")}</p>
        </div>
      );
    case "faq_list":
      return (
        <div className="space-y-3">
          <TextPair label="Title (optional)" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <ListEditor
            items={settings.items ?? []} max={20} addLabel="Add a question" onChange={(items) => set({ items })}
            blank={() => blankSettings("faq_list").items[0]}
            render={(s, patch, i) => (
              <>
                <TextPair label="Question" value={s} name="q" onChange={patch} errors={errors} path={`${path}.items.${i}`} />
                <TextPair label="Answer" value={s} name="a" rich onChange={patch} errors={errors} path={`${path}.items.${i}`} />
              </>
            )}
          />
        </div>
      );
    case "promo_banner":
      return (
        <div className="space-y-3">
          <TextPair label="Headline" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <TextPair label="Text" value={settings} name="text" rows={2} onChange={set} errors={errors} path={path} />
          <TextPair label="Button text (optional)" value={settings} name="button" onChange={set} errors={errors} path={path} />
          <LinkField label="Button link" value={settings.link} onChange={(link) => set({ link })} error={err("link")} path={`${path}.link`} />
          <ImageField label="Picture (upload, or choose from the brand library)" value={settings.image} onChange={(image) => set({ image })} error={err("image")} testId="promo-image" />
          <div className="space-y-1">
            <Label>{t("Picture side")}</Label>
            <select className={select} value={settings.align ?? "left"} onChange={(e) => set({ align: e.target.value })} aria-label={t("Picture side")}>
              <option value="left">{t("Text on the left, picture on the right")}</option>
              <option value="right">{t("Picture on the left, text on the right")}</option>
            </select>
          </div>
        </div>
      );
    case "callouts":
      return (
        <ListEditor
          items={settings.items ?? []} max={3} addLabel="Add a call-out" onChange={(items) => set({ items })}
          blank={() => blankSettings("callouts").items[0]}
          render={(s, patch, i) => (
            <>
              <div className="space-y-1">
                <Label>{t("Icon")}</Label>
                <select className={select} value={s.icon} onChange={(e) => patch({ icon: e.target.value })} aria-label={t("Icon")}>
                  {icons.map((ic) => <option key={ic} value={ic}>{ic}</option>)}
                </select>
                <FieldError message={errors[`${path}.items.${i}.icon`]} />
              </div>
              <TextPair label="Title" value={s} name="title" onChange={patch} errors={errors} path={`${path}.items.${i}`} />
              <TextPair label="Text" value={s} name="text" onChange={patch} errors={errors} path={`${path}.items.${i}`} />
              <TextPair label="Button text" value={s} name="button" onChange={patch} errors={errors} path={`${path}.items.${i}`} />
              <LinkField label="Button link" value={s.link} onChange={(link) => patch({ link })} error={errors[`${path}.items.${i}.link`]} path={`${path}.items.${i}.link`} />
            </>
          )}
        />
      );
    case "form_tiles":
      return (
        <div className="space-y-3">
          <TextPair label="Title (optional)" value={settings} name="title" onChange={set} errors={errors} path={path} />
          <ListEditor
            items={settings.tiles ?? []} max={12} addLabel="Add a dosage form" onChange={(tiles) => set({ tiles })}
            blank={() => blankSettings("form_tiles").tiles[0]}
            render={(tile, patch, i) => (
              <>
                <div className="space-y-1">
                  <Label>{t("Dosage form (as in the catalogue, e.g. Tablet, Capsule, Syrup)")}</Label>
                  <Input value={tile.form ?? ""} onChange={(e) => patch({ form: e.target.value })} aria-label={t("Dosage form")} />
                  <FieldError message={errors[`${path}.tiles.${i}.form`]} />
                </div>
                <TextPair label="Label" value={tile} name="label" onChange={patch} errors={errors} path={`${path}.tiles.${i}`} />
              </>
            )}
          />
        </div>
      );
    default:
      return null;
  }
}
