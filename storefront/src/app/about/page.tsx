import ContentPageView, { pageMetadata } from "@/components/ContentPageView";

export const generateMetadata = () => pageMetadata("about");

export default function AboutPage() {
  return <ContentPageView slug="about" />;
}
