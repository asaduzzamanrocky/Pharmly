import NotFoundText from "@/components/NotFoundText";

export const metadata = { title: "Page not found", robots: { index: false } };

/** Shown for an address that does not exist (a missing medicine, content page or order). */
export default function NotFound() {
  return <NotFoundText kind="notFound" />;
}
