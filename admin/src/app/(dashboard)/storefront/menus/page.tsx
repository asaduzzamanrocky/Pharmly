"use client";

import { useEffect, useState } from "react";
import { Loader2, Plus, Save, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import DraftBar from "@/components/storefront/DraftBar";
import { useLang } from "@/lib/i18n";
import { useStorefrontDraft, type MenuItem } from "@/lib/storefront";

type Where = "header" | "footer";
const TOP_MAX: Record<Where, number> = { header: 8, footer: 12 };

const blank = (): MenuItem => ({ label_en: "", label_bn: "", url: "", children: [] });

function Row({ item, path, errors, onChange, onRemove, onUp, onDown, canUp, canDown, nested }: {
  item: MenuItem;
  path: string;
  errors: Record<string, string>;
  onChange: (i: MenuItem) => void;
  onRemove: () => void;
  onUp: () => void;
  onDown: () => void;
  canUp: boolean;
  canDown: boolean;
  nested?: boolean;
}) {
  const { t } = useLang();
  const missing = item.label_en.trim() !== "" && item.label_bn.trim() === "";
  return (
    <div className={`rounded-lg border border-border p-3 space-y-2 ${nested ? "ml-6 bg-muted/30" : ""}`} data-testid={nested ? "menu-child" : "menu-item"}>
      <div className="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto] items-start">
        <div className="space-y-1">
          <Label className="text-xs">{t("Label (English)")}</Label>
          <Input value={item.label_en} onChange={(e) => onChange({ ...item, label_en: e.target.value })} aria-label={t("Label (English)")} data-testid="menu-label-en" />
          <FieldError message={errors[`${path}.label_en`]} />
        </div>
        <div className="space-y-1">
          <Label className="text-xs flex items-center gap-2">{t("Label (Bangla)")}{missing && <span className="rounded-full bg-warning/15 text-warning px-2 py-0.5 text-[10px] font-semibold">{t("Bangla missing")}</span>}</Label>
          <Input value={item.label_bn} onChange={(e) => onChange({ ...item, label_bn: e.target.value })} aria-label={t("Label (Bangla)")} />
          <FieldError message={errors[`${path}.label_bn`]} />
        </div>
        <div className="space-y-1">
          <Label className="text-xs">{t("Link")}</Label>
          <Input value={item.url} placeholder="/products" onChange={(e) => onChange({ ...item, url: e.target.value })} aria-label={t("Link")} data-testid="menu-url" />
          <FieldError message={errors[`${path}.url`]} />
        </div>
        <div className="flex gap-1 pt-5">
          <Button type="button" size="sm" variant="ghost" disabled={!canUp} aria-label={t("Move up")} onClick={onUp}>↑</Button>
          <Button type="button" size="sm" variant="ghost" disabled={!canDown} aria-label={t("Move down")} onClick={onDown}>↓</Button>
          <Button type="button" size="sm" variant="ghost" aria-label={t("Remove")} onClick={onRemove}><Trash2 className="h-4 w-4" /></Button>
        </div>
      </div>
      {!nested && (
        <div className="space-y-2">
          {item.children.map((c, ci) => (
            <Row
              key={ci} nested item={c} path={`${path}.children.${ci}`} errors={errors}
              onChange={(n) => onChange({ ...item, children: item.children.map((x, j) => (j === ci ? n : x)) })}
              onRemove={() => onChange({ ...item, children: item.children.filter((_, j) => j !== ci) })}
              onUp={() => onChange({ ...item, children: swap(item.children, ci, ci - 1) })}
              onDown={() => onChange({ ...item, children: swap(item.children, ci, ci + 1) })}
              canUp={ci > 0} canDown={ci < item.children.length - 1}
            />
          ))}
          {item.children.length < 8 && (
            <Button type="button" size="sm" variant="ghost" onClick={() => onChange({ ...item, children: [...item.children, blank()] })}>
              <Plus className="h-3 w-3 mr-1" />{t("Add a link under this one")}
            </Button>
          )}
        </div>
      )}
    </div>
  );
}

function swap<T>(list: T[], a: number, b: number): T[] {
  const next = [...list];
  [next[a], next[b]] = [next[b], next[a]];
  return next;
}

export default function MenuEditor() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const { draft, reload, save, saving } = useStorefrontDraft();
  const [menus, setMenus] = useState<{ header: MenuItem[]; footer: MenuItem[] } | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    const id = setTimeout(() => draft && setMenus(JSON.parse(JSON.stringify(draft.menus))), 0);
    return () => clearTimeout(id);
  }, [draft]);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can edit the storefront.")}</p>;
  if (!draft || !menus) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const dirty = JSON.stringify(menus) !== JSON.stringify(draft.menus);
  const set = (where: Where, list: MenuItem[]) => setMenus({ ...menus, [where]: list });

  const current = menus;
  async function saveMenus() {
    setErrors((await save({ menus: current })) ?? {});
  }

  const section = (where: Where, title: string, help: string) => (
    <section className="bg-card rounded-xl border border-border p-5 space-y-3" data-testid={`menu-${where}`}>
      <div>
        <h2 className="font-semibold text-lg">{t(title)}</h2>
        <p className="text-xs text-muted-foreground">{t(help)}</p>
      </div>
      <FieldError message={errors[`menus.${where}`]} />
      {menus[where].map((item, i) => (
        <Row
          key={i} item={item} path={`menus.${where}.${i}`} errors={errors}
          onChange={(n) => set(where, menus[where].map((x, j) => (j === i ? n : x)))}
          onRemove={() => set(where, menus[where].filter((_, j) => j !== i))}
          onUp={() => set(where, swap(menus[where], i, i - 1))}
          onDown={() => set(where, swap(menus[where], i, i + 1))}
          canUp={i > 0} canDown={i < menus[where].length - 1}
        />
      ))}
      {menus[where].length < TOP_MAX[where] && (
        <Button type="button" variant="outline" size="sm" onClick={() => set(where, [...menus[where], blank()])} data-testid={`add-${where}`}>
          <Plus className="h-4 w-4 mr-1" />{t("Add a link")}
        </Button>
      )}
    </section>
  );

  return (
    <div className="max-w-4xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Header and footer")}</h1>
        <p className="text-sm text-muted-foreground">{t("The links in the top menu and at the bottom of every page. Links can have one level of links under them. A link is https://..., tel:..., mailto:... or a path in the shop such as /products.")}</p>
      </div>
      <DraftBar draft={draft} reload={reload} dirty={dirty} />
      {section("header", "Header menu", "Up to 8 links. The search box, cart and sign-in stay as they are.")}
      {section("footer", "Footer menu", "Up to 12 links. The licence number, contact details and opening hours are always shown.")}
      <Button type="button" onClick={saveMenus} disabled={saving || !dirty} data-testid="save-menus">
        {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
        {t("Save draft")}
      </Button>
    </div>
  );
}
