import type { StoreConfig } from "@/lib/types";

/**
 * The layout shown when the config cannot be read (the API is down, or answered with something the storefront does not understand). It has
 * no medicines and no pictures, only the plain sections, so a visitor sees a working page with a way to the medicine list, never a blank one.
 */
export const STARTER: StoreConfig = {
  version: { id: 0, status: "fallback", sample: true, published_at: null },
  theme: { brand_color: "#c8323c", accent_color: "#fff1f0", button_style: "square", font_scale: 1, animation: "none" },
  seo: { title: "", description: "", share_image: null },
  menus: {
    header: [
      { label: "Medicines", url: "/products" },
      { label: "Track order", url: "/track" },
    ],
    footer: [
      { label: "Medicines", url: "/products" },
      { label: "Track order", url: "/track" },
      { label: "About", url: "/about" },
      { label: "Contact", url: "/contact" },
    ],
  },
  sections: [
    { id: "s1", type: "hero", slides: [{ title: "Genuine medicines, delivered to your door", subtext: "Order online from a licensed pharmacy.", button: "Shop medicines", link: "/products", image: null }] },
    { id: "s2", type: "request_banner", title: "Can't find your medicine?", text: "Tell us what you need and we will contact you when it is available.", button: "Request a medicine", link: "/request" },
    { id: "s3", type: "contact_hours", title: "Visit or call us" },
  ],
};
