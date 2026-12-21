"""Step 3: prove every figure in data/metrics.json is printed on the cited PDF page.

For each value the script formats it the way the reports print it
(thousands separators, e.g. 1,157,569,500,179) and searches the extracted text
of the cited page. A summed value (e.g. two deposit lines) is checked through
its parts. It also runs accounting identities as a sanity check:
  assets = liabilities + equity,  NII = interest income - interest expense,
  net profit = profit before tax - income tax.

Exit code 0 only when every value is found and every identity holds.
Usage:  python extraction/verify_metrics.py
"""
import json
import pathlib
import re
import sys

sys.stdout.reconfigure(encoding="utf-8")
ROOT = pathlib.Path(__file__).resolve().parent.parent
_cache = {}


def page_text(file_stem, page):
    if file_stem not in _cache:
        _cache[file_stem] = json.loads((ROOT / "data" / "pages" / f"{file_stem}.json").read_text(encoding="utf-8"))
    # Remove the spacing some PDFs put inside numbers ("991,319, 048, 071").
    return re.sub(r"(?<=[\d,])\s+(?=[\d,])", "", _cache[file_stem]["pages"][page - 1]["text"])


def on_page(stem, page, amount):
    return f"{amount:,}" in page_text(stem, page)


def main():
    data = json.loads((ROOT / "data" / "metrics.json").read_text(encoding="utf-8"))
    failures = 0
    checked = 0
    for e in data["entries"]:
        stem = pathlib.Path(e["source_file"]).stem
        label = f"{e['bank']} {e['fiscal_year']}"
        for key, spec in e["values"].items():
            amount, page = spec[0], spec[1]
            extra = spec[2] if len(spec) > 2 else None
            parts = extra["sum_of"] if extra else [amount]
            if extra and sum(parts) != amount:
                print(f"FAIL {label} {key}: parts do not add up to {amount:,}")
                failures += 1
            for part in parts:
                checked += 1
                if not on_page(stem, page, part):
                    print(f"FAIL {label} {key}: {part:,} not found on page {page} of {e['source_file']}")
                    failures += 1
        v = {k: s[0] for k, s in e["values"].items()}
        tol = 2  # statements are rounded to the unit, allow a rounding difference
        checks = [
            ("assets = liabilities + equity", v["total_assets"], v["total_liabilities"] + v["total_equity"]),
            ("NII = interest income - interest expense", v["net_interest_income"], v["interest_income"] - v["interest_expense"]),
            ("net profit = PBT - tax", v["net_profit"], v["profit_before_tax"] - v["income_tax"]),
        ]
        for name, a, b in checks:
            if abs(a - b) > tol:
                print(f"FAIL {label} identity {name}: {a:,} vs {b:,}")
                failures += 1
    print(f"Checked {checked} printed figures across {len(data['entries'])} bank-years: {failures} problem(s).")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
