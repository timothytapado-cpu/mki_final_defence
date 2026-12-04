import type { Request, Response, NextFunction } from "express";
import jwt from "jsonwebtoken";
import { q, one } from "../lib/db.js";
import { HttpError, forbidden } from "../lib/http.js";
import { audit } from "../lib/audit.js";

if (process.env.NODE_ENV === "production" && !process.env.JWT_SECRET) throw new Error("JWT_SECRET must be set in production");
export const JWT_SECRET = process.env.JWT_SECRET ?? "dev-only-secret-change-me";

export interface SessionUser {
  id: number;
  email: string;
  role: string; // role code
  roleId: number;
  status: string;
  permissions: string[];
}

declare global {
  namespace Express {
    interface Request { user?: SessionUser }
  }
}

/** Effective permissions = role permissions + user "allow" overrides − user "deny" overrides. */
export async function loadUser(userId: number): Promise<SessionUser | undefined> {
  const u = await one(
    `SELECT u.user_id, u.email, u.status, r.code AS role, r.role_id
       FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = $1`, [userId]);
  if (!u) return undefined;
  const perms = await q<{ code: string }>(
    `SELECT p.code FROM permissions p
      WHERE (p.permission_id IN (SELECT permission_id FROM role_permissions WHERE role_id = $2)
             OR p.permission_id IN (SELECT permission_id FROM user_permissions WHERE user_id = $1 AND effect = 'allow'))
        AND p.permission_id NOT IN (SELECT permission_id FROM user_permissions WHERE user_id = $1 AND effect = 'deny')
      ORDER BY p.code`, [userId, u.role_id]);
  return { id: u.user_id, email: u.email, role: u.role, roleId: u.role_id, status: u.status, permissions: perms.map((p) => p.code) };
}

export function issueSession(res: Response, userId: number, remember = false) {
  const token = jwt.sign({ sub: userId }, JWT_SECRET, { expiresIn: remember ? "30d" : "12h" });
  res.cookie("mki_session", token, {
    httpOnly: true, sameSite: "lax", secure: process.env.COOKIE_SECURE ? process.env.COOKIE_SECURE === "true" : process.env.NODE_ENV === "production",
    maxAge: (remember ? 30 * 24 : 12) * 3600 * 1000,
  });
}

export async function attachUser(req: Request, _res: Response, next: NextFunction) {
  const token = req.cookies?.mki_session;
  if (token) {
    try {
      const payload = jwt.verify(token, JWT_SECRET) as unknown as { sub: number };
      const u = await loadUser(Number(payload.sub));
      if (u && u.status !== "deactivated") req.user = u;
    } catch { /* invalid or expired token: treat as signed out */ }
  }
  next();
}

export function requireAuth(req: Request, _res: Response, next: NextFunction) {
  if (!req.user) throw new HttpError(401, "Please sign in");
  next();
}

/** Require every listed permission. Denials are written to the audit trail. */
export function requirePerm(...codes: string[]) {
  return async (req: Request, _res: Response, next: NextFunction) => {
    if (!req.user) throw new HttpError(401, "Please sign in");
    const missing = codes.filter((c) => !req.user!.permissions.includes(c));
    if (missing.length) {
      await audit(req, "access.denied", { name: "route", key: req.originalUrl }, { missing }, "denied");
      throw forbidden();
    }
    if (req.user.role === "B2B_PARTNER" && req.user.status !== "active") throw forbidden("Your business account is not approved yet");
    next();
  };
}
