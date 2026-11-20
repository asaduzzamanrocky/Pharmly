import ContentPageView, { pageMetadata } from "@/components/ContentPageView";

// Any other content page (delivery-information, returns-and-refunds, privacy-policy, terms, prescription-medicine-policy, faq ...).
// The API answers 404 for a name that is not a page, and then the visitor gets the normal "not found" page.
export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  return pageMetadata((await params).slug);
}

export default async function ContentPageRoute({ params }: { params: Promise<{ slug: string }> }) {
  return <ContentPageView slug={(await params).slug} />;
}
