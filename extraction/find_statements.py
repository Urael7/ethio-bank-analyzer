"""Step 2: locate the primary financial statement pages in each report.

Prints candidate PDF page numbers for the statement of financial position
(balance sheet) and the statement of profit or loss, so the figures can be
read from the audited statements rather than from narrative sections.

Usage:  python extraction/find_statements.py [FILE_STEM ...]
"""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
PAGES = ROOT / "data" / "pages"

RULES = {
    "balance_sheet": [r"statement of financial position|balance sheet", r"total assets", r"total liabilities"],
    "profit_loss": [r"profit or loss|income statement|profit and loss", r"interest income", r"(profit|income) before tax"],
}


def main(stems):
    files = sorted(PAGES.glob("*.json"))
    for f in files:
        if stems and f.stem not in stems:
            continue
        doc = json.loads(f.read_text(encoding="utf-8"))
        hits = {}
        for kind, pats in RULES.items():
            hits[kind] = [p["page"] for p in doc["pages"]
                          if all(re.search(rx, p["text"], re.I) for rx in pats)]
        print(f"{f.stem}: BS={hits['balance_sheet'][:8]} PL={hits['profit_loss'][:8]}")


if __name__ == "__main__":
    main(sys.argv[1:])
