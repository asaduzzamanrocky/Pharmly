"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import RequireLogin from "@/components/RequireLogin";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useCart } from "@/lib/cart";
import { taka, useI18n, type Key } from "@/lib/i18n";
import ContactButtons from "@/components/ContactButtons";
import type { Address, DeliveryQuote, PlacedOrder, Place, ShopSettings } from "@/lib/types";

const NEW = "new";

function Checkout() {
  const { t } = useI18n();
  const cart = useCart();
  const router = useRouter();
  const { customer } = useAuth();

  const [shop, setShop] = useState<ShopSettings | null>(null);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [addressId, setAddressId] = useState<string>(NEW);
  const [addr, setAddr] = useState({ recipient_name: "", recipient_phone: "", address_line: "", area: "", city: "" });
  const [delivery, setDelivery] = useState<"delivery" | "pickup">("delivery");
  const [payment, setPayment] = useState("cod");
  const [note, setNote] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [doctor, setDoctor] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [quote, setQuote] = useState<{ subtotal: string; tax_total: string; delivery_fee: string; total: string; prices_include_vat: boolean; delivery?: DeliveryQuote | null } | null>(null);
  // Delivery zones (when the shop switched them on): the customer picks division, district and area; the server prices the delivery.
  const [divisions, setDivisions] = useState<Place[]>([]);
  const [districts, setDistricts] = useState<Place[]>([]);
  const [areas, setAreas] = useState<Place[]>([]);
  const [divisionId, setDivisionId] = useState("");
  const [districtId, setDistrictId] = useState("");
  const [areaId, setAreaId] = useState("");
  const [noArea, setNoArea] = useState<string | null>(null);

  useEffect(() => {
    api.get<ShopSettings>("settings").then(setShop).catch(() => {});
    api
      .get<Address[]>("addresses")
      .then((list) => {
        setAddresses(list);
        const def = list.find((a) => a.is_default) ?? list[0];
        if (def) setAddressId(String(def.id));
      })
      .catch(() => {});
  }, []);

  const zones = shop?.delivery_zones_enabled === true;
  const savedAddr = addressId !== NEW ? addresses.find((a) => String(a.id) === addressId) : undefined;
  // The place used for the delivery quote: from the saved address, or from the selects.
  const placeDistrict = savedAddr ? String(savedAddr.district_id ?? "") : districtId;
  const placeArea = savedAddr ? String(savedAddr.area_id ?? "") : areaId;

  useEffect(() => {
    if (!zones) return;
    api.get<Place[]>("locations").then(setDivisions).catch(() => {});
  }, [zones]);
  useEffect(() => {
    if (!divisionId) return;
    api.get<Place[]>("locations", { parent_id: divisionId }).then(setDistricts).catch(() => {});
  }, [divisionId]);
  useEffect(() => {
    if (!districtId) return;
    api.get<Place[]>("locations", { parent_id: districtId }).then(setAreas).catch(() => {});
  }, [districtId]);

  const items = cart.buyable.map((l) => ({ medicine_id: l.medicine_id, sale_unit: l.sale_unit, quantity: l.quantity }));
  const itemsKey = JSON.stringify(items);

  // Ask the server for the real totals (VAT, delivery fee). Problems such as stock are shown here too.
  useEffect(() => {
    if (items.length === 0) return;
    // Zones on: the delivery charge needs the place. Until it is chosen there is no price (and no order).
    if (zones && delivery === "delivery" && !placeDistrict) {
      const t1 = setTimeout(() => {
        setQuote(null);
        setNoArea(null);
      }, 0);
      return () => clearTimeout(t1);
    }
    let current = true;
    const t0 = setTimeout(() => {
      api
        .post<{ subtotal: string; tax_total: string; delivery_fee: string; total: string; prices_include_vat: boolean; delivery?: DeliveryQuote | null }>("checkout/quote", {
          items, delivery_option: delivery, district_id: zones && delivery === "delivery" ? placeDistrict : undefined, area_id: zones && delivery === "delivery" ? placeArea : undefined,
        })
        .then((q) => {
          if (current) {
            setQuote(q);
            setError(null);
            setNoArea(null);
            if (q.delivery && !q.delivery.cod_allowed) setPayment((p) => (p === "cod" ? "bkash" : p));
          }
        })
        .catch((e) => {
          if (!current) return;
          if (e instanceof ApiError && e.errors.delivery_area) {
            setQuote(null);
            setNoArea(e.errors.delivery_area[0]);   // "We can't deliver to this area yet" + the pickup choice
            return;
          }
          setNoArea(null);
          setError(e instanceof ApiError ? e.message : t("checkout.cartCheckFailed"));
        });
    }, 0);
    return () => {
      current = false;
      clearTimeout(t0);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [itemsKey, delivery, zones, placeDistrict, placeArea]);

  if (cart.buyable.length === 0) {
    return (
      <div className="card p-6 text-center space-y-3">
        <p>{cart.lines.length === 0 ? t("cart.empty") : t("cart.unavailable")}</p>
        <Link href="/products" className="btn">{t("cart.continue")}</Link>
      </div>
    );
  }

  const set = (k: keyof typeof addr) => (e: React.ChangeEvent<HTMLInputElement>) => setAddr((a) => ({ ...a, [k]: e.target.value }));
  const codOff = quote?.delivery ? !quote.delivery.cod_allowed : false;
  const methods = (shop?.payment_methods ?? ["cod"]).filter((m) => !(m === "cod" && codOff));

  const place = async (e: React.FormEvent) => {
    e.preventDefault();
    if (cart.needsPrescription && !file) {
      setError(t("co.rxHelp"));
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const body: Record<string, unknown> = { items, delivery_option: delivery, payment_method: payment, note: note || null };
      if (delivery === "delivery") {
        if (addressId !== NEW) body.address_id = Number(addressId);
        else if (zones) {
          const d = districts.find((x) => String(x.id) === districtId);
          const a = areas.find((x) => String(x.id) === areaId);
          body.address = { ...addr, city: d?.name ?? "", area: a?.name ?? d?.name ?? "", district_id: Number(districtId), area_id: areaId ? Number(areaId) : null };
        } else body.address = addr;
      }
      const res = await api.post<PlacedOrder>("orders", body);
      cart.clear();

      if (file && res.order.requires_prescription) {
        const fd = new FormData();
        fd.append("file", file);
        if (doctor) fd.append("doctor_name", doctor);
        try {
          await api.post(`orders/${res.order.order_no}/prescriptions`, fd);
        } catch {
          /* the order page offers the upload again */
        }
      }

      if (res.payment.redirect_url) {
        window.location.href = res.payment.redirect_url;
        return;
      }
      router.push(`/orders/${res.order.order_no}?placed=1${res.payment.error ? `&payerr=${encodeURIComponent(res.payment.error)}` : ""}`);
    } catch (err) {
      if (err instanceof ApiError && err.code === "phone_not_verified") {
        router.push("/verify?next=%2Fcheckout");
        return;
      }
      setError(err instanceof ApiError ? err.message : t("common.wrong"));
      setBusy(false);
    }
  };

  return (
    <form onSubmit={place} className="grid lg:grid-cols-[1fr_20rem] gap-5 items-start">
      <div className="space-y-5">
        <h1 className="text-2xl font-bold">{t("co.title")}</h1>

        {customer && !customer.phone_verified && (
          <p className="bg-destructive/5 border border-destructive/20 p-3 text-sm">
            {t("verify.needed")}{" "}
            <Link href="/verify?next=%2Fcheckout" className="underline font-semibold">{t("verify.now")}</Link>
          </p>
        )}

        <section className="card p-4 space-y-2">
          <h2 className="font-bold">{t("co.delivery")}</h2>
          {(["delivery", "pickup"] as const).map((d) => (
            <label key={d} className="flex items-center gap-2 text-sm">
              <input type="radio" name="delivery" checked={delivery === d} onChange={() => setDelivery(d)} />
              {d === "delivery" ? t("co.home") : t("co.pickup")}
            </label>
          ))}
        </section>

        {delivery === "delivery" && (
          <section className="card p-4 space-y-3">
            <h2 className="font-bold">{t("co.address")}</h2>
            {addresses.length > 0 && (
              <select className="field" value={addressId} onChange={(e) => setAddressId(e.target.value)} aria-label={t("co.saved")}>
                {addresses.filter((a) => !zones || a.district_id).map((a) => (
                  <option key={a.id} value={a.id}>
                    {(a.label || a.recipient_name)} - {a.address_line}, {a.area}
                  </option>
                ))}
                <option value={NEW}>{t("co.newAddress")}</option>
              </select>
            )}
            {addressId === NEW && (
              <div className="grid sm:grid-cols-2 gap-3">
                <input className="field" placeholder={t("co.name")} value={addr.recipient_name} onChange={set("recipient_name")} required />
                <input className="field" placeholder={t("co.phone")} value={addr.recipient_phone} onChange={set("recipient_phone")} required inputMode="tel" />
                <input className="field sm:col-span-2" placeholder={t("co.line")} value={addr.address_line} onChange={set("address_line")} required />
                {zones ? (
                  <>
                    <select className="field" aria-label={t("co.division")} value={divisionId} required onChange={(e) => { setDivisionId(e.target.value); setDistrictId(""); setAreaId(""); setDistricts([]); setAreas([]); }}>
                      <option value="">{t("co.division")}</option>
                      {divisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                    </select>
                    <select className="field" aria-label={t("co.district")} value={districtId} required disabled={!divisionId} onChange={(e) => { setDistrictId(e.target.value); setAreaId(""); setAreas([]); }}>
                      <option value="">{t("co.district")}</option>
                      {districts.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                    </select>
                    {areas.length > 0 && (
                      <select className="field sm:col-span-2" aria-label={t("co.areaPick")} value={areaId} onChange={(e) => setAreaId(e.target.value)}>
                        <option value="">{t("co.areaPick")}</option>
                        {areas.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                      </select>
                    )}
                  </>
                ) : (
                  <>
                    <input className="field" placeholder={t("co.area")} value={addr.area} onChange={set("area")} required />
                    <input className="field" placeholder={t("co.city")} value={addr.city} onChange={set("city")} required />
                  </>
                )}
              </div>
            )}
            {zones && !placeDistrict && !noArea && <p className="text-sm text-muted-foreground">{t("co.pickPlace")}</p>}
            {noArea && (
              <div className="border border-destructive/30 bg-destructive/5 p-3 text-sm space-y-2" role="alert" data-testid="no-zone">
                <p>{noArea}</p>
                <button type="button" className="btn btn-outline" onClick={() => { setDelivery("pickup"); setNoArea(null); }}>{t("co.usePickup")}</button>
              </div>
            )}
          </section>
        )}

        <section className="card p-4 space-y-2">
          <h2 className="font-bold">{t("co.payment")}</h2>
          {methods.map((m) => (
            <label key={m} className="flex items-center gap-2 text-sm">
              <input type="radio" name="payment" checked={payment === m} onChange={() => setPayment(m)} />
              {t(`pay.${m}` as Key)}
            </label>
          ))}
          {payment !== "cod" && <p className="text-xs text-muted-foreground">{t("pay.sandboxNote")}</p>}
        </section>

        {cart.needsPrescription && (
          <section className="card p-4 space-y-2 border-destructive/30">
            <h2 className="font-bold">{t("co.rxTitle")}</h2>
            <p className="text-sm text-muted-foreground">{t("co.rxHelp")}</p>
            <input type="file" accept="image/jpeg,image/png,application/pdf" required onChange={(e) => setFile(e.target.files?.[0] ?? null)} aria-label={t("co.rxTitle")} />
            <input className="field" placeholder={t("co.doctor")} value={doctor} onChange={(e) => setDoctor(e.target.value)} maxLength={120} />
          </section>
        )}

        <textarea className="field" rows={2} placeholder={t("co.note")} value={note} onChange={(e) => setNote(e.target.value)} maxLength={500} />
      </div>

      <aside className="card p-4 space-y-2 lg:sticky lg:top-20">
        <ul className="text-sm space-y-1">
          {cart.lines.map((l) => (
            <li key={`${l.medicine_id}-${l.sale_unit}`} className="flex justify-between gap-2">
              <span className="truncate">{l.quantity} × {l.name} ({t(`unit.${l.sale_unit}` as Key)})</span>
              <span>{taka(Number(l.price) * l.quantity)}</span>
            </li>
          ))}
        </ul>
        <hr className="border-border" />
        {quote && (
          <div className="text-sm space-y-1">
            {quote.prices_include_vat ? (
              <>
                <p className="flex justify-between"><span>{t("cart.subtotalIncl")}</span><span>{taka(Number(quote.subtotal) + Number(quote.tax_total))}</span></p>
                <p className="flex justify-between text-muted-foreground"><span>{t("co.vatIncl")}</span><span>{taka(quote.tax_total)}</span></p>
              </>
            ) : (
              <>
                <p className="flex justify-between"><span>{t("cart.subtotal")}</span><span>{taka(quote.subtotal)}</span></p>
                <p className="flex justify-between"><span>{t("co.vat")}</span><span>{taka(quote.tax_total)}</span></p>
              </>
            )}
            <p className="flex justify-between"><span>{t("co.fee")}</span><span>{taka(quote.delivery_fee)}</span></p>
            {quote.delivery && (
              <div className="text-xs text-muted-foreground space-y-0.5" data-testid="delivery-info">
                <p>{t("co.zone")}: {quote.delivery.zone_name}</p>
                {quote.delivery.estimated_time && <p>{t("co.eta")}: {quote.delivery.estimated_time}</p>}
                {quote.delivery.free && <p className="text-success">{t("co.freeDel")}</p>}
                {!quote.delivery.free && quote.delivery.free_delivery_threshold && <p>{t("co.freeFrom")} {taka(quote.delivery.free_delivery_threshold)}</p>}
                {!quote.delivery.cod_allowed && <p>{t("co.codOff")}</p>}
              </div>
            )}
            <p className="flex justify-between font-bold text-base"><span>{t("co.total")}</span><span>{taka(quote.total)}</span></p>
          </div>
        )}
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
        <button className="btn w-full" disabled={busy || !quote}>{busy ? t("co.placing") : t("co.place")}</button>
        {/* A question before paying: Call and WhatsApp from the shop identity */}
        {shop && (shop.phone_tel || shop.whatsapp_link) && (
          <div className="border-t border-border pt-3 space-y-2" data-testid="checkout-help">
            <p className="text-sm font-medium">{t("need.help")}</p>
            <ContactButtons shop={shop} tone="light" />
          </div>
        )}
      </aside>
    </form>
  );
}

export default function CheckoutPage() {
  return (
    <RequireLogin>
      <Checkout />
    </RequireLogin>
  );
}
