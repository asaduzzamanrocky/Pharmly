import { Suspense } from "react";
import ProductList from "@/components/ProductList";

export const metadata = { title: "Medicines", description: "Browse and search medicines available to order online." };

export default function ProductsPage() {
  return (
    <Suspense fallback={<p>Loading...</p>}>
      <ProductList />
    </Suspense>
  );
}
