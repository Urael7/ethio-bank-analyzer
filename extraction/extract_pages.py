"""Step 1 of the pipeline: extract the text of every page of every annual report.

Output: data/pages/<FILE>.json  ->  {"file": ..., "pages": [{"page": 1, "text": "..."}, ...]}

The page number kept here is the PDF page number (1-based). It is what the
dashboard and the chatbot cite, so a reader can open the PDF at that page.

Usage:  python extraction/extract_pages.py
"""
import json
import pathlib
import sys

import unicodedata

import pymupdf  # PyMuPDF

ROOT = pathlib.Path(__file__).resolve().parent.parent
REPORTS = ROOT / "reports"
OUT = ROOT / "data" / "pages"


def main() -> int:
    manifest = json.loads((ROOT / "data" / "reports.json").read_text(encoding="utf-8"))
    OUT.mkdir(parents=True, exist_ok=True)
    for rep in manifest["reports"]:
        pdf = REPORTS / rep["file"]
        if not pdf.exists():
            print(f"MISSING {pdf.name}", file=sys.stderr)
            continue
        pages = []
        with pymupdf.open(pdf) as doc:
            for i, page in enumerate(doc, start=1):
                # NFKC turns ligatures such as "ﬁ" into plain "fi" so labels are searchable
                text = unicodedata.normalize("NFKC", page.get_text("text", sort=True))
                pages.append({"page": i, "text": text.strip()})
        empty = sum(1 for p in pages if len(p["text"]) < 30)
        (OUT / f"{pdf.stem}.json").write_text(
            json.dumps({"file": rep["file"], "bank": rep["bank"],
                        "fiscal_year": rep["fiscal_year"], "pages": pages},
                       ensure_ascii=False),
            encoding="utf-8")
        print(f"{pdf.name}: {len(pages)} pages, {empty} without text")
    return 0


if __name__ == "__main__":
    sys.exit(main())
