"use client";

import { useState } from "react";
import { Edit, Loader2, Plus, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import ActionMenu from "@/components/ui/action-menu";
import { FieldError, Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

type Row = { id: number } & Record<string, unknown>;

export interface FieldConfig {
  name: string;
  label: string;
  type?: "text" | "email" | "tel" | "number" | "textarea" | "select" | "checkbox";
  /** For type "number": the step (use "0.01" for money). */
  step?: string;
  /** Small help text under the field. */
  hint?: string;
  required?: boolean;
  placeholder?: string;
  /** For type "select": the choices. */
  options?: { value: string; label: string }[];
  /** Span both columns of the form grid. */
  wide?: boolean;
  /** Default value for new records. */
  defaultValue?: string | boolean;
}

export interface ColumnConfig<T> {
  header: string;
  render: (row: T) => React.ReactNode;
  className?: string;
}

interface Props<T extends Row> {
  title: string;
  description: string;
  singular: string;
  plural: string;
  endpoint: string;
  searchPlaceholder: string;
  columns: ColumnConfig<T>[];
  fields: FieldConfig[];
  /** Called after any create/update/delete (e.g. to refresh dropdown options). */
  onChanged?: () => void;
}

type FormValues = Record<string, string | boolean>;

function initialValues(fields: FieldConfig[], row?: Row): FormValues {
  const values: FormValues = {};
  for (const f of fields) {
    const raw = row ? row[f.name] : f.defaultValue;
    if (f.type === "checkbox") values[f.name] = row ? Boolean(raw) : (f.defaultValue as boolean) ?? false;
    else values[f.name] = raw === null || raw === undefined ? "" : String(raw);
  }
  return values;
}

function toPayload(fields: FieldConfig[], values: FormValues) {
  const payload: Record<string, unknown> = {};
  for (const f of fields) {
    const v = values[f.name];
    if (f.type === "checkbox") payload[f.name] = Boolean(v);
    else if (f.type === "select") payload[f.name] = v === "" ? null : Number.isNaN(Number(v)) ? v : Number(v);
    else payload[f.name] = typeof v === "string" && v.trim() === "" ? null : v;
  }
  return payload;
}

/**
 * A list + add/edit/delete page for simple catalogue tables
 * (brands, categories, units, suppliers), styled like the PharmaLy template.
 */
export default function SimpleCrudPage<T extends Row>(props: Props<T>) {
  const { t } = useLang();
  const { title, description, singular, plural, endpoint, searchPlaceholder, columns, fields, onChanged } = props;
  const { hasRole } = useAuth();
  const canEdit = hasRole("Admin", "Manager", "Pharmacist");
  const canDelete = hasRole("Admin", "Manager");

  const list = usePaginated<T>(endpoint, 10);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [editing, setEditing] = useState<T | "new" | null>(null);
  const [values, setValues] = useState<FormValues>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const [deleting, setDeleting] = useState<T | null>(null);

  const openForm = (row: T | "new") => {
    setEditing(row);
    setValues(initialValues(fields, row === "new" ? undefined : row));
    setErrors({});
  };

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editing) return;
    setSaving(true);
    setErrors({});
    try {
      const payload = toPayload(fields, values);
      if (editing === "new") await api.post(endpoint, payload);
      else await api.put(`${endpoint}/${editing.id}`, payload);
      toast.success(`${singular} ${editing === "new" ? "created" : "updated"}`);
      setEditing(null);
      await list.reload();
      onChanged?.();
    } catch (err) {
      const { message, fields: fieldErrors } = describeError(err);
      setErrors(fieldErrors);
      toast.error(message);
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    if (!deleting) return;
    setSaving(true);
    try {
      await api.delete(`${endpoint}/${deleting.id}`);
      toast.success(`${singular} deleted`);
      setDeleting(null);
      await list.reload();
      onChanged?.();
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setSaving(false);
    }
  };

  const colCount = columns.length + 1;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t(title)}</h1>
          <p className="text-muted-foreground mt-1">
            {description} ({list.meta?.total ?? 0} {plural.toLowerCase()})
          </p>
        </div>
        {canEdit && (
          <Button onClick={() => openForm("new")}>
            <Plus className="h-4 w-4 mr-2" /> Add {singular}
          </Button>
        )}
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder={searchPlaceholder} />
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                {columns.map((c) => (
                  <th key={c.header} className={cn(thClass, "text-left", c.className)}>
                    {c.header}
                  </th>
                ))}
                <th className={cn(thClass, "text-right")}>Actions</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={colCount}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search ? `No ${plural.toLowerCase()} match "${list.search}".` : `No ${plural.toLowerCase()} yet.`}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((row) => (
                  <tr key={row.id} className="hover:bg-muted/30 transition-colors">
                    {columns.map((c) => (
                      <td key={c.header} className={cn("px-5 py-3.5 text-sm text-foreground", c.className)}>
                        {c.render(row)}
                      </td>
                    ))}
                    <td className="px-5 py-3.5 text-right">
                      {(canEdit || canDelete) && (
                        <ActionMenu
                          activeMenu={openMenu}
                          menuId={String(row.id)}
                          setActiveMenu={setOpenMenu}
                          items={[
                            ...(canEdit ? [{ label: "Edit", icon: Edit, onClick: () => openForm(row) }] : []),
                            ...(canDelete
                              ? [{ label: "Delete", icon: Trash2, onClick: () => setDeleting(row), destructive: true }]
                              : []),
                          ]}
                        />
                      )}
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label={plural.toLowerCase()} onPage={list.setPage} />
      </div>

      {/* Add / Edit */}
      <Dialog open={!!editing} onOpenChange={(open) => !open && !saving && setEditing(null)}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>{editing === "new" ? `Add ${singular}` : `Edit ${singular}`}</DialogTitle>
          </DialogHeader>
          <form onSubmit={save} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              {fields.map((f) => (
                <div key={f.name} className={cn((f.wide || f.type === "textarea") && "sm:col-span-2")}>
                  {f.type === "checkbox" ? (
                    <label className="flex items-center gap-2 text-sm cursor-pointer mt-6">
                      <input
                        type="checkbox"
                        checked={Boolean(values[f.name])}
                        onChange={(e) => setValues({ ...values, [f.name]: e.target.checked })}
                        className="w-4 h-4 rounded border-gray-300"
                      />
                      {f.label}
                    </label>
                  ) : (
                    <>
                      <Label htmlFor={f.name}>
                        {f.label}
                        {f.required && <span className="text-destructive"> *</span>}
                      </Label>
                      {f.type === "textarea" ? (
                        <Textarea
                          id={f.name}
                          value={String(values[f.name] ?? "")}
                          placeholder={f.placeholder}
                          onChange={(e) => setValues({ ...values, [f.name]: e.target.value })}
                        />
                      ) : f.type === "select" ? (
                        <select
                          id={f.name}
                          className={selectClass}
                          value={String(values[f.name] ?? "")}
                          required={f.required}
                          onChange={(e) => setValues({ ...values, [f.name]: e.target.value })}
                        >
                          <option value="">{f.required ? `Select ${f.label.toLowerCase()}` : "None"}</option>
                          {(f.options ?? [])
                            .filter((o) => editing === "new" || o.value !== String(editing?.id))
                            .map((o) => (
                              <option key={o.value} value={o.value}>
                                {o.label}
                              </option>
                            ))}
                        </select>
                      ) : (
                        <Input
                          id={f.name}
                          type={f.type ?? "text"}
                          step={f.type === "number" ? f.step ?? "1" : undefined}
                          min={f.type === "number" ? "0" : undefined}
                          value={String(values[f.name] ?? "")}
                          required={f.required}
                          placeholder={f.placeholder}
                          onChange={(e) => setValues({ ...values, [f.name]: e.target.value })}
                        />
                      )}
                    </>
                  )}
                  {f.hint && <p className="text-[11px] text-muted-foreground mt-1">{f.hint}</p>}
                  <FieldError message={errors[f.name]} />
                </div>
              ))}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setEditing(null)} disabled={saving}>
                Cancel
              </Button>
              <Button type="submit" disabled={saving}>
                {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                {editing === "new" ? "Create" : "Update"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Delete */}
      <Dialog open={!!deleting} onOpenChange={(open) => !open && !saving && setDeleting(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Delete {singular}</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-muted-foreground">
            Are you sure you want to delete{" "}
            <span className="font-semibold text-foreground">{String(deleting?.name ?? "")}</span>? This action cannot be
            undone.
          </p>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleting(null)} disabled={saving}>
              Cancel
            </Button>
            <Button variant="destructive" onClick={remove} disabled={saving}>
              {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
              Delete
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
