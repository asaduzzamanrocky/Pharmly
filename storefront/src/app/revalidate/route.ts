import { timingSafeEqual } from "node:crypto";
import { revalidatePath, revalidateTag } from "next/cache";
import { CONFIG_TAG } from "@/lib/config";

/**
 * The API calls this right after the storefront is published (header x-revalidate-secret = REVALIDATE_SECRET), so the change shows at once without
 * a rebuild. Without the secret set here, or with a wrong one, the answer is a plain 404 and nothing happens; the storefront still refreshes itself
 * within 10 seconds.
 */
export async function POST(req: Request) {
  const secret = process.env.REVALIDATE_SECRET || "";
  const given = req.headers.get("x-revalidate-secret") || "";
  const a = Buffer.from(secret);
  const b = Buffer.from(given);
  if (!secret || a.length !== b.length || !timingSafeEqual(a, b)) return new Response("Not found", { status: 404 });
  revalidateTag(CONFIG_TAG, { expire: 0 });
  revalidateTag("directory", { expire: 0 });
  revalidatePath("/", "layout");
  return Response.json({ ok: true });
}
