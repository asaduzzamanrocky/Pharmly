import fs from "node:fs";
import http from "node:http";
import path from "node:path";
import { timingSafeEqual } from "node:crypto";

/**
 * The OPTIONAL upload page (off unless you run "image-worker web"): upload a sheet into inbox/, see last-run.txt, download the import ZIPs.
 * It listens on 127.0.0.1 only (reach it through an SSH tunnel), needs a long random token as the password, refuses other Host names (DNS
 * rebinding) and cross-site posts, and limits the upload size.
 */
export function createWebServer(cfg, token) {
  if (!token || token.length < 32) throw new Error("Set IMAGE_WORKER_WEB_TOKEN to a random string of at least 32 characters (for example: openssl rand -hex 32).");
  const max = cfg.webMaxUploadMB * 1048576;
  const same = (a, b) => a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

  const zips = () => {
    const out = path.join(cfg.home, "outbox");
    return fs.readdirSync(out).sort().reverse().slice(0, 20).flatMap((d) => (fs.statSync(path.join(out, d)).isDirectory() ? fs.readdirSync(path.join(out, d)).filter((f) => /^(import-.*\.zip|report\.xlsx)$/.test(f)).map((f) => `${d}/${f}`) : []));
  };

  const page = () => `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Image worker</title>
<style>body{font:16px system-ui;max-width:42rem;margin:2rem auto;padding:0 16px}pre{background:#f3f3f3;padding:1rem;white-space:pre-wrap}</style>
<h1>Image worker</h1>
<p>Upload a sheet (.xlsx or .csv). It goes to inbox/ and is processed by the service.</p>
<input type="file" id="f" accept=".xlsx,.csv"> <button id="b">Upload</button> <span id="s"></span>
<h2>Last run</h2><pre>${esc(fs.existsSync(path.join(cfg.home, "last-run.txt")) ? fs.readFileSync(path.join(cfg.home, "last-run.txt"), "utf8") : "nothing yet")}</pre>
<h2>Downloads</h2><ul>${zips().map((z) => `<li><a href="/download/${esc(z)}">${esc(z)}</a></li>`).join("") || "<li>none yet</li>"}</ul>
<script>document.getElementById("b").onclick=async()=>{const f=document.getElementById("f").files[0],s=document.getElementById("s");if(!f)return;s.textContent="Uploading...";const r=await fetch("/upload?name="+encodeURIComponent(f.name),{method:"POST",headers:{"X-Image-Worker":"1"},body:f});s.textContent=await r.text()}</script>`;

  return http.createServer((req, res) => {
    const send = (status, body, type = "text/plain; charset=utf-8", extra = {}) => {
      res.writeHead(status, { "Content-Type": type, "X-Content-Type-Options": "nosniff", "Cache-Control": "no-store", "Content-Security-Policy": "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'", ...extra });
      res.end(body);
    };
    const host = String(req.headers.host ?? "").replace(/:\d+$/, "");
    if (!["localhost", "127.0.0.1", "[::1]"].includes(host)) return send(421, "Use http://localhost (through your SSH tunnel).");
    const [, basic] = /^Basic (.+)$/.exec(String(req.headers.authorization ?? "")) ?? [];
    const password = basic ? Buffer.from(basic, "base64").toString("utf8").split(":").slice(1).join(":") : "";
    if (!same(password, token)) return send(401, "Password required (any user name, the token as password).", "text/plain; charset=utf-8", { "WWW-Authenticate": 'Basic realm="image-worker"' });

    const url = new URL(req.url, "http://localhost");
    if (req.method === "GET" && url.pathname === "/") return send(200, page(), "text/html; charset=utf-8");
    if (req.method === "GET" && url.pathname.startsWith("/download/")) {
      const rel = decodeURIComponent(url.pathname.slice("/download/".length));
      if (!zips().includes(rel)) return send(404, "Not found");
      return send(200, fs.readFileSync(path.join(cfg.home, "outbox", rel)), "application/octet-stream", { "Content-Disposition": `attachment; filename="${path.basename(rel)}"` });
    }
    if (req.method === "POST" && url.pathname === "/upload") {
      if (req.headers["x-image-worker"] !== "1") return send(403, "Refused");
      const name = path.basename(String(url.searchParams.get("name") ?? "")).replace(/[^A-Za-z0-9._-]/g, "_").replace(/^\.+/, "");
      if (!/\.(xlsx|csv)$/i.test(name)) return send(422, "Only .xlsx or .csv files.");
      const parts = [];
      let size = 0;
      req.on("data", (c) => {
        size += c.length;
        if (size > max) {
          send(413, `The file is larger than ${cfg.webMaxUploadMB} MB.`);
          req.destroy();
        } else parts.push(c);
      });
      req.on("end", () => {
        if (res.writableEnded) return;
        const tmp = path.join(cfg.home, "inbox", `.${name}.part`);
        fs.writeFileSync(tmp, Buffer.concat(parts));
        fs.renameSync(tmp, path.join(cfg.home, "inbox", name));
        send(200, `Saved ${name} to inbox/.`);
      });
      return;
    }
    send(404, "Not found");
  });
}
