import { Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { money0 } from "../lib/format";

// Figma: "Red: B2C / Charcoal: B2B"
export const SERIES = { B2C: "#c8102e", B2B: "#1e293b" } as const;
const axis = { fontSize: 11, fill: "#64748b" };
const compact = (v: number) => (Math.abs(v) >= 1e6 ? `₱${(v / 1e6).toFixed(1)}M` : Math.abs(v) >= 1e3 ? `₱${Math.round(v / 1e3)}k` : `₱${v}`);

type Row = Record<string, string | number>;

export function LineTrend({ data, keys = ["B2C", "B2B"], money = true, height = 280 }: { data: Row[]; keys?: string[]; money?: boolean; height?: number }) {
  return (
    <div style={{ height }}>
      <ResponsiveContainer>
        <LineChart data={data} margin={{ top: 8, right: 12, left: 0, bottom: 0 }}>
          <CartesianGrid stroke="#e2e8f0" vertical={false} />
          <XAxis dataKey="label" tick={axis} axisLine={false} tickLine={false} />
          <YAxis tick={axis} axisLine={false} tickLine={false} width={56} tickFormatter={money ? compact : undefined} />
          <Tooltip formatter={(v) => (money ? money0(Number(v)) : Number(v).toLocaleString())} />
          <Legend iconType="plainline" wrapperStyle={{ fontSize: 12 }} />
          {keys.map((k, i) => <Line key={k} type="monotone" dataKey={k} stroke={(SERIES as any)[k] ?? ["#c8102e", "#1e293b", "#94a3b8"][i]} strokeWidth={2} dot={false} />)}
        </LineChart>
      </ResponsiveContainer>
    </div>
  );
}

export function BarCompare({ data, keys = ["B2C", "B2B"], money = true, height = 280, stacked }: { data: Row[]; keys?: string[]; money?: boolean; height?: number; stacked?: boolean }) {
  return (
    <div style={{ height }}>
      <ResponsiveContainer>
        <BarChart data={data} margin={{ top: 8, right: 12, left: 0, bottom: 0 }}>
          <CartesianGrid stroke="#e2e8f0" vertical={false} />
          <XAxis dataKey="label" tick={axis} axisLine={false} tickLine={false} />
          <YAxis tick={axis} axisLine={false} tickLine={false} width={56} tickFormatter={money ? compact : undefined} />
          <Tooltip formatter={(v) => (money ? money0(Number(v)) : Number(v).toLocaleString())} cursor={{ fill: "#f8fafc" }} />
          {keys.length > 1 && <Legend wrapperStyle={{ fontSize: 12 }} />}
          {keys.map((k, i) => <Bar key={k} dataKey={k} stackId={stacked ? "s" : undefined} fill={(SERIES as any)[k] ?? ["#c8102e", "#1e293b", "#94a3b8"][i]} radius={stacked ? 0 : [4, 4, 0, 0]} maxBarSize={36} />)}
        </BarChart>
      </ResponsiveContainer>
    </div>
  );
}

/** Horizontal share bar, e.g. B2C vs B2B revenue split. */
export function ShareBar({ parts }: { parts: { label: string; value: number; color: string }[] }) {
  const total = parts.reduce((s, p) => s + p.value, 0) || 1;
  return (
    <div>
      <div className="flex h-3 rounded-full overflow-hidden bg-paper">
        {parts.map((p) => <div key={p.label} style={{ width: `${(p.value / total) * 100}%`, background: p.color }} />)}
      </div>
      <div className="flex gap-6 mt-3 text-[12px] flex-wrap">
        {parts.map((p) => <span key={p.label} className="flex items-center gap-2"><span className="size-2.5 rounded-sm" style={{ background: p.color }} />{p.label} • {Math.round((p.value / total) * 100)}%</span>)}
      </div>
    </div>
  );
}

/** Horizontal bars for a single ranked list, e.g. collections by payment method or accounts by role. */
export function HBar({ data, money = true, color = "#c8102e", height }: { data: { label: string; value: number }[]; money?: boolean; color?: string; height?: number }) {
  return (
    <div style={{ height: height ?? Math.max(120, data.length * 40 + 24) }}>
      <ResponsiveContainer>
        <BarChart data={data} layout="vertical" margin={{ top: 4, right: 16, left: 0, bottom: 0 }}>
          <CartesianGrid stroke="#e2e8f0" horizontal={false} />
          <XAxis type="number" tick={axis} axisLine={false} tickLine={false} tickFormatter={money ? compact : undefined} allowDecimals={false} />
          <YAxis type="category" dataKey="label" tick={axis} axisLine={false} tickLine={false} width={130} />
          <Tooltip formatter={(v) => (money ? money0(Number(v)) : Number(v).toLocaleString())} cursor={{ fill: "#f8fafc" }} />
          <Bar dataKey="value" name={money ? "Amount" : "Count"} fill={color} radius={[0, 4, 4, 0]} maxBarSize={22} />
        </BarChart>
      </ResponsiveContainer>
    </div>
  );
}
