import { createHash } from "node:crypto";
import sharp from "sharp";
import { SkipError } from "./net.mjs";

sharp.cache(false);

/** The real type, from the first bytes (never from the name or the server's header). */
export function sniff(buf) {
  if (buf.length >= 3 && buf[0] === 0xff && buf[1] === 0xd8 && buf[2] === 0xff) return "jpeg";
  if (buf.length >= 8 && buf.subarray(0, 8).equals(Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]))) return "png";
  if (buf.length >= 12 && buf.subarray(0, 4).toString("latin1") === "RIFF" && buf.subarray(8, 12).toString("latin1") === "WEBP") return "webp";
  if (buf.length >= 16 && buf.subarray(4, 8).toString("latin1") === "ftyp") {
    const brands = buf.subarray(8, Math.min(buf.length, 64)).toString("latin1");
    if (/avif|avis/.test(brands)) return "avif";
  }
  return null;
}

const OPTIONS = { failOn: "error", limitInputPixels: 100_000_000 };

/** A 64-bit difference hash (9 x 8 grey pixels): copies of one picture get (nearly) the same value. */
export async function dhash(buf) {
  const raw = await sharp(buf, OPTIONS).rotate().flatten({ background: "#ffffff" }).resize(9, 8, { fit: "fill" }).grayscale().raw().toBuffer();
  const channels = raw.length / 72;
  let bits = "";
  for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) bits += raw[(y * 9 + x) * channels] > raw[(y * 9 + x + 1) * channels] ? "1" : "0";
  return BigInt("0b" + bits).toString(16).padStart(16, "0");
}

export function distance(a, b) {
  let v = BigInt("0x" + a) ^ BigInt("0x" + b);
  let n = 0;
  while (v) {
    n += Number(v & 1n);
    v >>= 1n;
  }
  return n;
}

/** A plain, flat picture says nothing: such hashes only match when equal. */
export function samePicture(a, b) {
  const ones = distance(a, "0000000000000000");
  return distance(a, b) <= (ones <= 6 || ones >= 58 ? 0 : 4);
}

export const sha256 = (buf) => createHash("sha256").update(buf).digest("hex");

/** Checks the picture; throws SkipError with the reason. */
export async function inspect(buf, minShortSide) {
  const type = sniff(buf);
  if (!type) throw new SkipError("not a JPEG, PNG, WebP or AVIF picture (checked by its content)");
  let meta;
  try {
    meta = await sharp(buf, OPTIONS).metadata();
    await sharp(buf, OPTIONS).resize(8, 8, { fit: "inside" }).raw().toBuffer(); // decodes: a broken file fails here
  } catch {
    throw new SkipError("the picture is broken or too big to decode");
  }
  const [w, h] = (meta.orientation ?? 1) >= 5 ? [meta.height, meta.width] : [meta.width, meta.height];
  if (Math.min(w, h) < minShortSide) throw new SkipError(`too small: ${w}x${h} (the shorter side must be at least ${minShortSide} px)`);
  return { type, width: w, height: h };
}

/**
 * AVIF and WebP at each width (never enlarged); the 1280 px files are made smaller until they are under the budget (as tools/media/optimise.mjs
 * does). Everything is re-encoded, so camera data and anything hidden are removed (sharp keeps no metadata).
 */
export async function optimise(buf, info, widths, budget1280KB) {
  let sizes = widths.filter((w) => w <= info.width);
  if (info.width < Math.max(...widths) && !sizes.includes(info.width)) sizes.push(info.width);
  sizes.sort((a, b) => a - b);
  const base = sharp(buf, OPTIONS).rotate().flatten({ background: "#ffffff" });
  const out = [];
  for (const width of sizes) {
    for (const format of ["avif", "webp"]) {
      let quality = format === "avif" ? 50 : 76;
      for (;;) {
        const pipeline = base.clone().resize({ width, withoutEnlargement: true });
        const { data, info: made } = await (format === "avif" ? pipeline.avif({ quality, effort: 4 }) : pipeline.webp({ quality })).toBuffer({ resolveWithObject: true });
        if (width !== 1280 || data.length <= budget1280KB * 1024 || quality <= 30) {
          out.push({ width: made.width, height: made.height, format, data });
          break;
        }
        quality -= 6;
      }
    }
  }
  return out;
}
