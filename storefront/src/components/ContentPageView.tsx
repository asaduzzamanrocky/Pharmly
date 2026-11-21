import { cookies } from "next/headers";
import { notFound } from "next/navigation";
import type { Metadata } from "next";
import { serverGet } from "@/lib/api";
import type { ContentPage, ShopSettings } from "@/lib/types";
import ContactCard from "@/components/ContactCard";

async function language(): Promise<"en" | "bn"> {
  return (await cookies()).get("lang")?.value === "bn" ? "bn" : "en";
}

export async function loadPage(slug: string): Promise<ContentPage | null> {
  return serverGet<ContentPage>(`pages/${slug}`, undefined, await language());
}

/** Title and description for search engines come from the page itself (and the shop name, through the page template of the layout). */
export async function pageMetadata(slug: string): Promise<Metadata> {
  const page = await loadPage(slug);
  if (!page) return { title: "Page not found", robots: { index: false } };
  // A page nobody has reviewed yet (still the template text) is not offered to search engines.
  return { title: page.title, description: page.description || undefined, alternates: { canonical: `/${slug}` }, robots: page.status === "reviewed" ? undefined : { index: false } };
}

/**
 * One content page. The text was cleaned by the API (only paragraph, heading, bold, italic, list and link are left, links are https / mailto / tel),
 * so it is shown as it is. The contact page also shows the live contact details and the buttons.
 */
export default async function ContentPageView({ slug }: { slug: string }) {
  const page = await loadPage(slug);
  if (!page) notFound();
  const shop = slug === "contact" ? await serverGet<ShopSettings>("settings", undefined, await language()) : null;

  return (
    <article className="card p-6 max-w-3xl space-y-4" data-testid={`page-${slug}`}>
      <h1 className="text-2xl font-bold">{page.title}</h1>
      <div className="content-page" dangerouslySetInnerHTML={{ __html: page.body }} />
      {slug === "contact" && <ContactCard shop={shop} />}
    </article>
  );
}
