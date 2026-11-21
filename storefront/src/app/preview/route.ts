import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { PREVIEW_COOKIE } from "@/lib/config";

/** The admin's Preview button opens /preview?token=...: the token (30 minutes, made by the API) is kept in a cookie and the visitor lands on the home page showing the draft. */
export async function GET(req: Request) {
  const token = new URL(req.url).searchParams.get("token") ?? "";
  if (/^[a-z0-9]{40}$/.test(token)) {
    (await cookies()).set(PREVIEW_COOKIE, token, { httpOnly: true, sameSite: "lax", secure: process.env.NODE_ENV === "production", path: "/", maxAge: 30 * 60 });
  }
  redirect("/");
}
