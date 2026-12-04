/** File storage for business documents and payment proofs (object keys are stored in the database). */
import fs from "node:fs/promises";
import path from "node:path";
import crypto from "node:crypto";
import { bad } from "../lib/http.js";

export const UPLOAD_DIR = path.resolve(process.env.UPLOAD_DIR ?? "uploads");
const MAX_BYTES = 5 * 1024 * 1024;

/** Save a base64 data URL and return its object key. */
export async function saveDataUrl(dataUrl: string, allowed: Record<string, string>, prefix = "", extFromName?: string) {
  const m = dataUrl.match(/^data:([\w/+.-]+);base64,(.*)$/);
  if (!m || !allowed[m[1]]) throw bad(`Files must be ${Object.values(allowed).map((e) => e.toUpperCase()).join(", ")}`);
  const buf = Buffer.from(m[2], "base64");
  if (buf.length > MAX_BYTES) throw bad("Each file must be 5 MB or smaller");
  await fs.mkdir(UPLOAD_DIR, { recursive: true });
  const ext = extFromName ? path.extname(extFromName).toLowerCase() || `.${allowed[m[1]]}` : `.${allowed[m[1]]}`;
  const key = `${prefix}${crypto.randomUUID()}${ext}`;
  await fs.writeFile(path.join(UPLOAD_DIR, key), buf);
  return { key, mime: m[1] };
}

export const objectPath = (key: string) => path.join(UPLOAD_DIR, path.basename(key));
