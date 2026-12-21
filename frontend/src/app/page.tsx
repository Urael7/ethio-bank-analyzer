"use client";

import { useEffect, useState } from "react";
import Dashboard from "@/components/Dashboard";
import type { Dataset } from "@/lib/types";

export default function Home() {
  const [data, setData] = useState<Dataset | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch("/api/dashboard", { headers: { Accept: "application/json" } })
      .then(async (r) => {
        if (!r.ok) throw new Error(`The API returned ${r.status}`);
        return r.json();
      })
      .then(setData)
      .catch((e) => setError(`${e.message}. Is the Laravel backend running on port 8000?`));
  }, []);

  if (error)
    return <div className="m-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{error}</div>;
  if (!data) return <div className="p-6 text-sm text-gray-500">Loading financial data…</div>;
  return <Dashboard data={data} />;
}
