"use client";

import { useEffect, useRef, useState } from "react";
import ReactMarkdown from "react-markdown";
import type { ChatAnswer, Dataset } from "@/lib/types";
import { BANK_SHORT, fyLabel, pdfLink } from "@/lib/format";

const EXAMPLES = [
  "Which bank recorded the highest net profit over the three years?",
  "How has each bank's total asset value changed?",
  "Compare the loan-to-deposit ratios of the selected banks.",
  "Which bank experienced the highest year-over-year profit growth?",
  "What risks did Bank of Abyssinia highlight in its 2023/24 report?",
];

type Message =
  | { role: "user"; text: string }
  | { role: "assistant"; data: ChatAnswer }
  | { role: "error"; text: string };

export default function ChatPanel({ data, onClose }: { data: Dataset; onClose?: () => void }) {
  const [messages, setMessages] = useState<Message[]>([]);
  const [input, setInput] = useState("");
  const [busy, setBusy] = useState(false);
  const endRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    endRef.current?.scrollIntoView({ behavior: "smooth" });
  }, [messages, busy]);

  const reportId = (bank: string, fileName: string) =>
    data.reports.find((r) => r.bank === bank && r.file_name === fileName)?.id;

  async function ask(question: string) {
    const q = question.trim();
    if (!q || busy) return;
    setMessages((m) => [...m, { role: "user", text: q }]);
    setInput("");
    setBusy(true);
    try {
      const res = await fetch("/api/chat", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ question: q }),
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(json.message ?? `Request failed (${res.status})`);
      setMessages((m) => [...m, { role: "assistant", data: json as ChatAnswer }]);
    } catch (e) {
      setMessages((m) => [...m, { role: "error", text: e instanceof Error ? e.message : "Something went wrong" }]);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex h-full flex-col bg-white">
      <div className="flex items-center justify-between border-b border-gray-200 px-4 py-3">
        <div>
          <h2 className="text-sm font-semibold text-gray-900">Ask the reports</h2>
          <p className="text-xs text-gray-500">Answers come only from the collected annual reports, with sources.</p>
        </div>
        {onClose && (
          <button onClick={onClose} className="rounded-md px-2 py-1 text-sm text-gray-500 hover:bg-gray-100" aria-label="Close chat">
            ✕
          </button>
        )}
      </div>

      <div className="flex-1 space-y-4 overflow-y-auto px-4 py-4">
        {messages.length === 0 && (
          <div className="space-y-2">
            <p className="text-xs font-medium uppercase tracking-wide text-gray-400">Try asking</p>
            {EXAMPLES.map((ex) => (
              <button
                key={ex}
                onClick={() => ask(ex)}
                className="block w-full rounded-lg border border-gray-200 px-3 py-2 text-left text-sm text-gray-700 hover:border-gray-300 hover:bg-gray-50"
              >
                {ex}
              </button>
            ))}
          </div>
        )}

        {messages.map((m, i) =>
          m.role === "user" ? (
            <div key={i} className="ml-8 rounded-2xl rounded-br-sm bg-gray-900 px-3 py-2 text-sm text-white">
              {m.text}
            </div>
          ) : m.role === "error" ? (
            <div key={i} className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
              {m.text}
            </div>
          ) : (
            <div key={i} className="space-y-2">
              {!m.data.grounded && (
                <div className="rounded-md bg-amber-50 px-2 py-1 text-xs text-amber-800">
                  ⚠ Not found in the collected reports, so no figures were given.
                </div>
              )}
              <div className="prose-chat text-sm text-gray-800">
                <ReactMarkdown>{m.data.answer}</ReactMarkdown>
              </div>
              {m.data.sources.length > 0 && (
                <div className="space-y-1.5">
                  <p className="text-xs font-medium uppercase tracking-wide text-gray-400">Sources</p>
                  {m.data.sources.map((s) => {
                    const id = reportId(s.bank, s.file_name);
                    return (
                      <a
                        key={s.id}
                        href={id ? pdfLink(id, s.page) : "#"}
                        target="_blank"
                        rel="noreferrer"
                        className="block rounded-lg border border-gray-200 px-3 py-2 text-xs hover:bg-gray-50"
                      >
                        <span className="font-semibold text-gray-900">
                          [{s.id}] {BANK_SHORT[s.bank]} · {fyLabel(s.fiscal_year)} · {s.file_name} · p.
                          {s.pages ? s.pages.join(", ") : s.page}
                        </span>
                        <span className="mt-0.5 line-clamp-2 block text-gray-500">{s.excerpt}</span>
                      </a>
                    );
                  })}
                </div>
              )}
              <p className="text-[11px] text-gray-400">Retrieval: {m.data.retrieval.mode}</p>
            </div>
          ),
        )}
        {busy && <div className="animate-pulse text-sm text-gray-400">Reading the reports…</div>}
        <div ref={endRef} />
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          ask(input);
        }}
        className="flex gap-2 border-t border-gray-200 p-3"
      >
        <input
          value={input}
          onChange={(e) => setInput(e.target.value)}
          maxLength={500}
          placeholder="e.g. Compare CBE and Awash net profit"
          className="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-gray-500"
        />
        <button
          type="submit"
          disabled={busy || input.trim().length < 3}
          className="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-40"
        >
          Ask
        </button>
      </form>
    </div>
  );
}
