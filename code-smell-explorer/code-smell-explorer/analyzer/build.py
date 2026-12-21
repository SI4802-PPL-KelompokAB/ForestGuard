"""Run the whole analysis and write the data files for the website."""
import json
import os
import subprocess
import sys
import time
from collections import defaultdict, Counter

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import corpus
import clones
import smells
import docs
from catalog import SMELLS, PRIORITY_LEGEND, SMELL_INDEX

OUT = sys.argv[1] if len(sys.argv) > 1 else os.path.dirname(HERE)   # the code-smell-explorer folder
WEIGHT = {1: 16, 2: 8, 3: 4, 4: 2, 5: 1}


def _git(args):
    try:
        return subprocess.check_output(["git", "-C", corpus.ROOT] + args, stderr=subprocess.DEVNULL).decode().strip()
    except Exception:
        return ""


def _repo_slug():
    url = _git(["config", "--get", "remote.origin.url"])
    if url.endswith(".git"):
        url = url[:-4]
    if "github.com" in url:
        return url.split("github.com", 1)[1].lstrip(":/")
    return "PPL-AA-SI4801/foodbridge-project"


SOURCE_COMMIT = os.environ.get("GITHUB_SHA") or _git(["rev-parse", "HEAD"]) or "unknown"
SOURCE_REPO = os.environ.get("GITHUB_REPOSITORY") or _repo_slug()
SOURCE_BRANCH = os.environ.get("GITHUB_REF_NAME") or _git(["rev-parse", "--abbrev-ref", "HEAD"]) or "main"

parsed = corpus.load()
classes, known = corpus.build_classes(parsed)
dup, pair_lines = clones.detect(parsed)
file_to_class = {d["file"]: fq for fq, d in classes.items()}
findings = smells.detect_all(classes, dup, pair_lines, file_to_class)

# ---- documentation tags and centrality
for fq, d in classes.items():
    tags, notes = docs.tags_for(fq)
    d["docs"] = tags
    d["doc_notes"] = notes
    d["hot"] = (len([t for t in tags if t != "SUPPORT"]) >= 2) or d["ca"] >= 8

# ---- finalise priorities
by_class = defaultdict(list)
for i, f in enumerate(findings):
    d = classes[f["class"]]
    p = f["base"]
    notes = []
    if d["hot"] and p >= 3:
        p -= 1
        notes.append("raised one level: class is central (%s)" % (
            "referenced by both documents" if len([t for t in d["docs"] if t != "SUPPORT"]) >= 2
            else "fan-in %d" % d["ca"]))
    if f["confidence"] == "low" and p < 3:
        p = 3
        notes.append("capped at P3: static proxy with low confidence")
    elif f["confidence"] == "medium" and p < 2:
        p = 2
        notes.append("capped at P2: heuristic detector")
    f["priority"] = p
    f["adjust"] = notes
    f["id"] = "F%03d" % (i + 1)
    by_class[f["class"]].append(f)

for fq, d in classes.items():
    fs = by_class.get(fq, [])
    d["findings"] = [f["id"] for f in sorted(fs, key=lambda f: (f["priority"], f["smell"]))]
    d["worst"] = min([f["priority"] for f in fs] or [6])
    d["risk"] = sum(WEIGHT[f["priority"]] for f in fs)
    cnt = Counter(f["priority"] for f in fs)
    d["prio_counts"] = {str(k): cnt.get(k, 0) for k in range(1, 6)}
    d["smell_ids"] = sorted({f["smell"] for f in fs})

# ---- package metrics
pk = defaultdict(list)
for fq, d in classes.items():
    pk[d["namespace"]].append(fq)
packages = []
for ns, members in sorted(pk.items()):
    mset = set(members)
    ca_set = set()
    ce_app = set()
    ce_all = set()
    for fq in members:
        d = classes[fq]
        for o in d["out_refs"]:
            if o in mset:
                continue
            ce_all.add(o)
            if o.lower().startswith("app\\"):
                ce_app.add(o)
        for u in d["used_by"]:
            if u not in mset:
                ca_set.add(u)
    na = len([m for m in members if classes[m]["abstract"]])
    A = na / float(len(members))
    ce = len(ce_app)
    I = ce / float(ca_set.__len__() + ce) if (ca_set or ce) else 0.0
    ce_t = len(ce_all)
    I_t = ce_t / float(len(ca_set) + ce_t) if (ca_set or ce_t) else 0.0
    packages.append({"name": ns, "classes": len(members), "abstract": na, "sloc": sum(classes[m]["sloc"] for m in members),
                     "ca": len(ca_set), "ce_app": ce, "ce_total": ce_t, "I": round(I, 2), "I_total": round(I_t, 2),
                     "A": round(A, 2), "D": round(abs(A + I - 1), 2), "D_total": round(abs(A + I_t - 1), 2),
                     "members": sorted(members),
                     "worst": min([classes[m]["worst"] for m in members]),
                     "risk": sum(classes[m]["risk"] for m in members),
                     "depends_on": sorted({classes[o]["namespace"] for m in members for o in classes[m]["out_refs"]
                                           if o in classes and classes[o]["namespace"] != ns}),
                     })

# ---- compact class records
def compact_method(m, long_prio=None):
    return {"name": m["name"], "vis": m["vis"], "static": m["static"], "abstract": m["abstract"],
            "line": m["line"], "end": m["end_line"], "sloc": m["sloc"], "cc": m["cc"],
            "params": m["nparams"], "depth": m["maxdepth"], "atfd": m["atfd"], "laa": m["laa"],
            "fdp": m["fdp"], "dup": m.get("dup_lines", 0), "arr": m["arr_keys"], "long": m.get("long_prio", 0),
            "unused": m["unused_params"], "chains": len(m["chains"]), "switch": m["switches"]}


class_records = []
for fq in sorted(classes):
    d = classes[fq]
    rec = {k: d[k] for k in ("fqcn", "name", "namespace", "kind", "abstract", "file", "line", "end_line",
                              "extends", "implements", "loc", "sloc", "comment_lines", "commented_code_lines",
                              "comment_ratio", "nom", "npm", "nof", "nconst", "wmc", "max_cc", "avg_cc",
                              "rfc", "lcom1", "lcom4", "lcom4_stateful", "dit", "dit_app", "noc", "cbo", "ca",
                              "ce", "ce_app", "dup_lines", "dup_pct", "worst", "risk", "prio_counts", "docs",
                              "doc_notes", "hot", "findings", "smell_ids", "arr_keys", "yii_app",
                              "max_method_sloc", "lcom_groups", "fields", "public_fields", "traits")}
    rec["out_refs"] = [o for o in d["out_refs"] if o in classes]
    rec["external_refs"] = [o for o in d["out_refs"] if o not in classes]
    rec["used_by"] = d["used_by"]
    rec["clone_partners"] = d["clone_partners"]
    rec["clone_regions"] = d["clone_regions"]
    rec["package"] = d["namespace"]
    rec["methods"] = [compact_method(m) for m in d["methods"]]
    rec["commented_code_ranges"] = smells._compress(d["commented_code_ranges"])
    class_records.append(rec)

edges = []
for fq, d in classes.items():
    for o in d["out_refs"]:
        if o in classes:
            edges.append([fq, o])

# ---- summary
tot = {"classes": len(classes), "files": len(parsed), "sloc": sum(d["sloc"] for d in classes.values()),
       "methods": sum(d["nom"] for d in classes.values()), "wmc": sum(d["wmc"] for d in classes.values()),
       "findings": len(findings)}
prio_tot = Counter(f["priority"] for f in findings)
smell_tot = defaultdict(lambda: Counter())
for f in findings:
    smell_tot[f["smell"]][f["priority"]] += 1
smell_catalog = []
for s in SMELLS:
    row = dict(s)
    row["count"] = sum(smell_tot[s["id"]].values())
    row["by_priority"] = {str(k): smell_tot[s["id"]].get(k, 0) for k in range(1, 6)}
    row["classes"] = len({f["class"] for f in findings if f["smell"] == s["id"]})
    smell_catalog.append(row)

meta = {
    "generated": time.strftime("%Y-%m-%d %H:%M UTC", time.gmtime()),
    "repo": SOURCE_REPO, "branch": SOURCE_BRANCH, "commit": SOURCE_COMMIT,
    "documents": ["CONTROLLER", "MODEL", "SERVICE", "SUPPORT"],
    "priority_legend": {str(k): {"label": v[0], "meaning": v[1]} for k, v in PRIORITY_LEGEND.items()},
    "totals": tot, "priority_totals": {str(k): prio_tot.get(k, 0) for k in range(1, 6)},
    "thresholds": {"wmc": [20, 50], "cbo": [10, 20], "rfc": [50, 100], "dit": [3, 5], "noc": [5, 10],
                   "lcom4": [2, 4], "sloc": [300, 800], "nom": [15, 30], "cc": [10, 25], "dup_pct": [10, 30]},
}

os.makedirs(OUT, exist_ok=True)
analysis = {"meta": meta, "classes": class_records, "findings": findings, "packages": packages,
            "smells": smell_catalog, "edges": edges}
with open(os.path.join(OUT, "data.js"), "w") as fh:
    fh.write("window.ANALYSIS = ")
    json.dump(analysis, fh, separators=(",", ":"))
    fh.write(";\n")

sources = {}
for rel, text, cl, comments, toks in parsed:
    sources[rel] = text
with open(os.path.join(OUT, "sources.js"), "w") as fh:
    fh.write("window.SOURCES = ")
    json.dump(sources, fh, separators=(",", ":"))
    fh.write(";\n")

# ---- console report
print("classes", tot["classes"], "sloc", tot["sloc"], "findings", tot["findings"])
print("by priority", dict(prio_tot))
for s in smell_catalog:
    if s["count"]:
        print("%-28s %3d findings in %2d classes  %s" % (s["id"], s["count"], s["classes"], s["by_priority"]))
print()
for rec in sorted(class_records, key=lambda r: -r["risk"])[:15]:
    print("%-42s risk %3d worst P%s  sloc %4d wmc %3d cbo %3d dup %4.1f%%" % (
        rec["fqcn"][:42], rec["risk"], rec["worst"], rec["sloc"], rec["wmc"], rec["cbo"], rec["dup_pct"]))
print()
for p in packages:
    print("%-24s n=%2d Ca=%2d Ce_app=%2d I=%.2f A=%.2f D=%.2f" % (p["name"], p["classes"], p["ca"], p["ce_app"], p["I"], p["A"], p["D"]))
