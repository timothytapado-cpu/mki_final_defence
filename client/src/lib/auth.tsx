import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { api } from "./api";

export interface User {
  id: number; email: string; role: string; status: string; permissions: string[];
  displayName?: string; businessName?: string;
}

interface AuthCtx {
  user: User | null; loading: boolean;
  refresh: () => Promise<User | null>;
  logout: () => Promise<void>;
  can: (perm: string) => boolean;
}

const Ctx = createContext<AuthCtx>(null!);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const refresh = useCallback(async () => {
    const r = await api.get<{ user: User | null }>("/auth/me").catch(() => ({ user: null }));
    setUser(r.user);
    setLoading(false);
    return r.user;
  }, []);
  useEffect(() => { refresh(); }, [refresh]);
  const logout = async () => { await api.post("/auth/logout"); setUser(null); };
  const can = (p: string) => !!user?.permissions.includes(p);
  return <Ctx.Provider value={{ user, loading, refresh, logout, can }}>{children}</Ctx.Provider>;
}

export const useAuth = () => useContext(Ctx);

/** Where each role lands after signing in. */
export function homeFor(u: User | null): string {
  if (!u) return "/";
  switch (u.role) {
    case "B2C_CUSTOMER": return "/shop";
    case "B2B_PARTNER": return u.status === "active" ? "/b2b" : "/b2b/status";
    case "SUPER_ADMIN": return "/admin";
    case "FINANCE": return "/finance";
    case "PURCHASING": return "/purchasing";
    case "MARKETING": return "/marketing";
    default: return "/";
  }
}
