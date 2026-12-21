"""Print the extracted text of given pages: python extraction/show_page.py FILE_STEM 12 13"""
import json, pathlib, sys
sys.stdout.reconfigure(encoding="utf-8")
ROOT = pathlib.Path(__file__).resolve().parent.parent
doc = json.loads((ROOT / "data" / "pages" / f"{sys.argv[1]}.json").read_text(encoding="utf-8"))
for n in map(int, sys.argv[2:]):
    print(f"===== {sys.argv[1]} page {n} =====")
    print(doc["pages"][n - 1]["text"])
