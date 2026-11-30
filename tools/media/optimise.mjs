// node tools/media/optimise.mjs [--in design-reference/media] [--out storefront/public/images/brand]
// Makes web copies of the brand pictures: AVIF and WebP at 384, 640, 768, 1280 and 1920 px wide (never enlarged), the 1280 size under about 200 KB, a tiny blur
// placeholder, and a manifest (storefront/public/images/brand/manifest.json, copied to api/resources/brand-images.json for the API). The originals are
// never touched or committed (design-reference/ is git-ignored). Also copies the Lottie animation(s) found next to them. Safe to run again.
import fs from "node:fs";
import path from "node:path";
import { createRequire } from "node:module";
import { fileURLToPath } from "node:url";

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, "..", "..");
const arg = (n, d) => (process.argv.includes(n) ? process.argv[process.argv.indexOf(n) + 1] : d);
const inDir = path.resolve(root, arg("--in", "design-reference/media"));
const outDir = path.resolve(root, arg("--out", "storefront/public/images/brand"));
const sharp = createRequire(path.join(root, "storefront", "package.json"))("sharp");
const map = JSON.parse(fs.readFileSync(path.join(here, "brand-images.json"), "utf8"));
// 384 and 768 fit phones (a 360 to 430 px screen at 1.75x needs about 700 px; a banner there about 300 px)
const WIDTHS = [384, 640, 768, 1280, 1920];
const BUDGET_1280 = 200 * 1024;

fs.mkdirSync(outDir, { recursive: true });
const manifest = {};
const animations = [];
const kb = (b) => `${Math.round(b / 1024)} KB`;

/** Encode at a quality, lowering it until the file is under the budget (when there is one). */
async function encode(img, format, width, budget) {
  const base = img.clone().resize({ width, withoutEnlargement: true });
  let q = format === "avif" ? 50 : 74;
  for (;;) {
    const buf = await (format === "avif" ? base.clone().avif({ quality: q, effort: 4 }) : base.clone().webp({ quality: q })).toBuffer();
    if (!budget || buf.length <= budget || q <= 30) return { buf, q };
    q -= 6;
  }
}

for (const file of fs.readdirSync(inDir).sort()) {
  const ext = path.extname(file).toLowerCase();
  if (ext === ".json") {
    fs.mkdirSync(path.join(outDir, "..", "..", "animations"), { recursive: true });
    const slug = file.replace(/-20\d\d-\d\d-\d\d-\d\d-\d\d-\d\d-utc/, "").replace(/\.json$/, "").replace(/-illustration$/, "");
    const target = path.join(outDir, "..", "..", "animations", `${slug}.json`);
    // minified copy of the Lottie file (same content, no whitespace)
    fs.writeFileSync(target, JSON.stringify(JSON.parse(fs.readFileSync(path.join(inDir, file), "utf8"))));
    animations.push(slug);
    console.log(`animation ${slug}.json  ${kb(fs.statSync(target).size)}`);
    continue;
  }
  if (![".webp", ".jpg", ".jpeg", ".png"].includes(ext)) continue;
  const key = Object.keys(map).filter((k) => !k.startsWith("_") && file.startsWith(k)).sort((a, b) => b.length - a.length)[0];
  if (!key) {
    console.warn(`SKIPPED (no line in tools/media/brand-images.json): ${file}`);
    continue;
  }
  const { slug, alt_en, use } = map[key];
  const img = sharp(path.join(inDir, file), { failOn: "none" }).rotate();
  const meta = await img.metadata();
  const files = { avif: {}, webp: {} };
  const sizes = WIDTHS.filter((w) => w <= meta.width).concat(meta.width < WIDTHS[0] ? [meta.width] : []);
  for (const w of sizes) {
    for (const format of ["avif", "webp"]) {
      const { buf, q } = await encode(img, format, w, w === 1280 ? BUDGET_1280 : 0);
      const name = `${slug}-${w}.${format}`;
      fs.writeFileSync(path.join(outDir, name), buf);
      files[format][w] = `/images/brand/${name}`;
      console.log(`${name.padEnd(40)} ${kb(buf.length).padStart(8)} (quality ${q})`);
    }
  }
  const small = await img.clone().resize({ width: 24 }).webp({ quality: 30 }).toBuffer();
  const top = Math.max(...sizes);
  manifest[slug] = { slug, alt_en, alt_bn: "", use, width: top, height: Math.round((meta.height * top) / meta.width), blur: `data:image/webp;base64,${small.toString("base64")}`, sizes, files };
}

fs.writeFileSync(path.join(outDir, "manifest.json"), JSON.stringify(manifest, null, 1));
fs.mkdirSync(path.join(root, "api", "resources"), { recursive: true });
fs.writeFileSync(path.join(root, "api", "resources", "brand-images.json"), JSON.stringify(manifest, null, 1));
fs.writeFileSync(path.join(root, "api", "resources", "brand-animations.json"), JSON.stringify(animations.sort(), null, 1));
console.log(`
${Object.keys(manifest).length} pictures, ${animations.length} animation(s). Manifest written (storefront and api).`);
