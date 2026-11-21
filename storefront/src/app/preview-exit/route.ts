import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { PREVIEW_COOKIE } from "@/lib/config";

/** Leaves the preview: the cookie is removed and the published storefront is shown again. */
export async function GET() {
  (await cookies()).delete(PREVIEW_COOKIE);
  redirect("/");
}
