import Link from "next/link";
import { serverGet } from "@/lib/api";
import type { Category, Product } from "@/lib/types";
import HomeView from "@/components/HomeView";

export const metadata = { title: "Genuine medicines delivered to your door" };

export default async function HomePage() {
  const data = await serverGet<{ featured: Product[]; categories: Category[] }>("home");

  return data ? (
    <HomeView featured={data.featured} categories={data.categories} />
  ) : (
    <div className="card p-6 text-center">
      <p>The shop is not reachable right now.</p>
      <Link href="/" className="btn mt-3">Try again</Link>
    </div>
  );
}
