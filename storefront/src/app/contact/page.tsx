import ContentPageView, { pageMetadata } from "@/components/ContentPageView";

export const generateMetadata = () => pageMetadata("contact");

export default function ContactPage() {
  return <ContentPageView slug="contact" />;
}
