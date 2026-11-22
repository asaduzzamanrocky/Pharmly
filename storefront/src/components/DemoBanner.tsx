/** The client demo is built with NEXT_PUBLIC_DEMO_MODE=true (docs/demo-windows.md). */
export const DEMO_MODE = process.env.NEXT_PUBLIC_DEMO_MODE === "true";

/** A visible strip at the very top of every storefront page of the demo. Shows nothing outside demo mode. */
export default function DemoBanner() {
  if (!DEMO_MODE) return null;

  return (
    <div role="note" data-testid="demo-banner" className="w-full bg-amber-300 text-amber-950 text-center text-sm font-semibold px-3 py-1.5">
      DEMO: fake data, nothing here is real
    </div>
  );
}
