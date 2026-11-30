// Shapes returned by the Laravel /api/store/* endpoints.

export type SaleUnit = "unit" | "strip" | "box";

export interface Pack {
  unit: SaleUnit;
  size: number;
  price: string;
  max_qty: number;
}

export interface MedicinePicture {
  src: string;
  srcset: string;
  width: number;
  height: number;
  alt: string;
  /** AVIF and WebP copies, best first. */
  sources?: { type: string; srcset: string }[];
  /** Present when the licence asks for credit (CC BY, CC BY-SA). */
  attribution?: { text: string; url: string | null; licence: string | null; licence_url: string | null };
  /** A generic illustration (product pages only): not a photo of this medicine. */
  illustrative?: boolean;
  note?: string;
}

export interface Product {
  id: number;
  name: string;
  generic_name: string | null;
  brand: string | null;
  category: { id: number; name: string } | null;
  dosage_form: string | null;
  strength: string | null;
  /** The approved picture (a srcset with its real size and alt text in the visitor's language); null = draw the placeholder for the dosage form. */
  image?: MedicinePicture | null;
  units_per_strip: number;
  strips_per_box: number;
  requires_prescription: boolean;
  /** Controlled medicine: never listed, ordered or requested online; only a page saying it is sold in the shop. */
  controlled?: boolean;
  store_only?: boolean;
  stock_status?: "in_stock" | "low_stock" | "out_of_stock" | "store_only";
  /** Marked for the online store (a medicine can be in stock in the shop but not sold online). */
  sold_online?: boolean;
  can_request?: boolean;
  in_stock: boolean;
  low_stock: boolean;
  can_order_online: boolean;
  price_per_unit: string | null;
  tax_rate: string;
  packs: Pack[];
  /** 1 = same generic, strength and form; 2 = same generic, different strength or form (warn). */
  alt_level?: 1 | 2;
  alternatives?: Product[];
  alternatives_note?: string | null;
  /** Catalogue facts, always present on a detail page. */
  facts?: { manufacturer: string | null; pack_details: string | null };
  /** The reviewed generic description (null unless a pharmacist reviewed it). Other brands of the generic come from the catalogue. */
  description?: MedicineDescription | null;
  /** The same medicine in the public Medicine directory; null when the directory is off or does not list it. */
  directory?: { id: number; slug: string } | null;
  /** Listed from the catalogue for information only: no price, cannot be ordered or requested; its page is the directory page. */
  catalogue_only?: boolean;
  other_brands?: { id: number; name: string; strength: string; dosage_form: string; brand: string | null; packs: Pack[]; in_stock: boolean; price_per_unit: string | null }[];
}

export interface DescSection {
  key: string;
  title: string;
  html: string;
}

export interface MedicineDescription {
  generic: string;
  notice: string | null;
  source: string | null;
  sections: DescSection[];
  components: { generic: string; notice: string | null; sections: DescSection[] }[];
  short_description?: string | null;
  storage_note?: string | null;
}

export interface Category {
  id: number;
  name: string;
  product_count: number;
}

export interface Page<T> {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
  /** The deepest page a customer can open; with more pages than this the list says to use search. */
  max_page?: number;
  limited?: boolean;
}

/** A content page (About, Privacy policy ...), already in the visitor's language and cleaned by the API. */
export interface ContentPage {
  slug: string;
  title: string;
  description: string;
  /** Safe HTML: paragraph, heading, bold, italic, list, link. */
  body: string;
  language: "en" | "bn";
  status: "template" | "edited" | "reviewed";
  updated_at: string | null;
}

export interface PageLink {
  slug: string;
  title: string;
}

export interface OpeningDay {
  mode: "closed" | "24h" | "hours";
  /** One or two ranges; a close time that is not after the open time means after midnight (the next day). */
  ranges?: { open: string; close: string }[];
}

export interface ShopSettings {
  shop_name: string;
  /** The shop name in Bangla; empty when the shop has not entered one. */
  shop_name_bn?: string;
  shop_address: string;
  shop_phone: string;
  /** tel:+8801... built by the API from a validated number; null when there is no phone. */
  phone_tel?: string | null;
  whatsapp?: string;
  /** https://wa.me/8801... ; null when there is no WhatsApp number. */
  whatsapp_link?: string | null;
  shop_email?: string;
  map_url?: string;
  opening_hours?: Record<string, OpeningDay>;
  /** At least one day is open: the hours may be shown. */
  hours_filled?: boolean;
  /** The shop's timezone, for "open now" (Asia/Dhaka). */
  timezone?: string;
  social?: { facebook?: string; instagram?: string; youtube?: string; tiktok?: string };
  logo_url?: string | null;
  favicon_url?: string | null;
  licence_no: string;
  delivery_fee: string;
  delivery_zones_enabled?: boolean;
  prices_include_vat: boolean;
  online_rx_enabled: boolean;
  payment_methods: string[];
}

export interface Customer {
  id: number;
  name: string;
  phone: string;
  /** The phone number was proved with a one-time code. Needed to place orders. */
  phone_verified: boolean;
  /** Linked to the shop's own customer record (only after verification). */
  linked_to_shop_customer: boolean;
}

export interface Address {
  id: number;
  label: string | null;
  recipient_name: string;
  recipient_phone: string;
  address_line: string;
  area: string;
  city: string;
  district_id?: number | null;
  area_id?: number | null;
  is_default: boolean;
}

export interface Place {
  id: number;
  type: "division" | "district" | "area";
  name: string;
  name_bn: string | null;
}

/** What the server worked out for the delivery address (delivery zones switched on). */
export interface DeliveryQuote {
  zone_name: string;
  kind: "inside" | "outside";
  partner_name: string;
  estimated_time: string | null;
  cod_allowed: boolean;
  free: boolean;
  free_delivery_threshold: string | null;
}

export type OrderStatus = "pending" | "on_hold" | "confirmed" | "packed" | "shipped" | "delivered" | "cancelled";

export interface Order {
  id: number;
  order_no: string;
  status: OrderStatus;
  placed_at: string;
  prices_include_vat: boolean;
  subtotal: string;
  tax_total: string;
  delivery_fee: string;
  delivery_zone?: { name: string; estimated_time: string | null } | null;
  total: string;
  payment: { method: string; status: string; reference: string | null };
  delivery_option: "delivery" | "pickup";
  address: { recipient_name: string; recipient_phone: string; address_line: string; area: string; city: string } | null;
  requires_prescription: boolean;
  items: { id: number; name: string; sale_unit: string; quantity: number; line_total: string; tax_amount: string }[];
  delivery: { courier: string; tracking_no: string | null; status: string } | null;
  prescriptions: { id: number; status: string; reject_reason: string | null }[];
  needs_prescription_upload: boolean;
  timeline: Record<"placed" | "confirmed" | "packed" | "shipped" | "delivered" | "cancelled", string | null>;
  cancel_reason: string | null;
  can_cancel: boolean;
  can_pay: boolean;
}

export interface PlacedOrder {
  order: Order;
  payment: { redirect_url: string | null; error: string | null };
}

// ---- the editable storefront (GET /api/store/config) ----

export interface CfgImage {
  src: string;
  srcset: string;
  /** AVIF sources (brand library pictures); the browser takes them when it can. */
  avif_srcset?: string;
  /** A tiny blurred copy (data address) drawn behind the picture while it loads. */
  blur?: string | null;
  width: number;
  height: number;
  alt: string;
}

export interface CfgMenuItem {
  label: string;
  url: string;
  children?: { label: string; url: string }[];
}

export interface CfgSlide {
  title: string;
  subtext: string;
  button: string;
  link: string | null;
  image: CfgImage | null;
}

/** One section of the home page, already in the visitor's language, with its medicines looked up and filtered by the server. */
export type CfgSection = { id: number | string; type: string } & (
  | { type: "hero"; slides: CfgSlide[] }
  | { type: "announcement"; text: string; link: string | null }
  | { type: "trust_strip"; items: { icon: string; title: string; text: string }[] }
  | { type: "category_tiles"; title: string; tiles: { category_id: number; name: string; image: CfgImage | null }[] }
  | { type: "medicine_row"; title: string; source: string; products: Product[] }
  | { type: "request_banner"; title: string; text: string; button: string; link: string }
  | { type: "delivery_strip"; text: string; link: string }
  | { type: "text_block"; title: string; body: string }
  | { type: "contact_hours"; title: string }
  | { type: "faq_list"; title: string; items: { question: string; answer: string }[] }
  | { type: "promo_banner"; title: string; text: string; button: string; link: string | null; image: CfgImage | null; align: "left" | "right" }
  | { type: "callouts"; items: { icon: string; title: string; text: string; button: string; link: string | null }[] }
  | { type: "form_tiles"; title: string; tiles: { form: string; label: string; image: CfgImage | null }[] }
);

export interface StoreConfig {
  version: { id: number; status: string; sample: boolean; published_at: string | null };
  theme: { brand_color: string; accent_color: string; button_style: "square" | "rounded"; font_scale: number; animation?: string };
  seo: { title: string; description: string; share_image: CfgImage | null };
  menus: { header: CfgMenuItem[]; footer: CfgMenuItem[] };
  sections: CfgSection[];
  /** Replacement placeholder pictures chosen by an Admin, by dosage-form kind. */
  placeholders?: Partial<Record<import("./placeholder").PlaceholderKey, CfgImage>>;
}
