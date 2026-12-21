# Code Smell Explorer

Static website that presents a code-smell and object-oriented-metrics analysis of the classes referenced by
`MAIN-SEQUENCE.md` and `DOWNLOAD-SEQUENCE.md` (repo `yudhiwidyatama/deferredrevenue`, branch `psbtunai-sonnet`).

## Continuous analysis (GitHub Actions)

`.github/workflows/code-smell-analysis.yml` runs the analysis automatically:

* **When:** on every push to `psbtunai-sonnet` that touches `controllers/`, `models/`, `library/`, `commands/`,
  the explorer itself or the workflow file, and on demand (*Actions > Code smell analysis > Run workflow*).
* **What it does:** runs `analyzer/build.py`, syntax-checks the generated files and JS, writes a summary to the run page,
  and uploads the whole site as the artifact **`code-smell-explorer-<commit sha>`** (kept 30 days).
* **Commit back:** it also commits the generated `data.js` and `sources.js` to the branch (commit message ends with
  `[skip ci]`), so `code-smell-explorer/index.html` works straight from a checkout. For manual runs there is a
  *commit_results* checkbox; untick it to produce only the artifact.

The About page and `data.js` then show the commit that was analysed (taken from `GITHUB_SHA`).

## Build locally and open it

`data.js` (analysis results, ~600 KB) and `sources.js` (copy of the analysed PHP files, ~750 KB) are generated files
and git-ignored locally (the workflow force-adds them). Create them from the repository root (Python 3.8+, no packages):

```
python3 code-smell-explorer/analyzer/build.py
```

Then double-click `code-smell-explorer/index.html` (works from `file://`, no server, no internet),
or serve the folder: `cd code-smell-explorer && python3 -m http.server 8080`.
Until the build has run, `index.html` shows a message saying so.

| Page | What it shows |
|---|---|
| Overview | KPIs, findings by priority and by smell, top-risk classes, class x smell heat map |
| Classes | sortable/filterable table of CK metrics + worst priority; per-class detail with Smells, Methods, Dependencies, Clones and highlighted Source tabs |
| Smells | the Beck & Fowler smell catalogue, how each is detected, tiers, refactorings and all findings |
| Metrics | distribution of every metric, top-15 charts, scatter plot, definitions and thresholds |
| Packages | Martin's Ca / Ce / I / A / D, main-sequence chart, package dependency matrix |
| Traceability | which classes come from which document |
| About | scope, priority rubric 1 (urgent) .. 5 (minor), limitations |

The scope selector (top right) restricts every page to classes from one document.

## Files

* `index.html`, `css/`, `js/` - the site (vanilla JS, no dependencies)
* `data.js` - analysis results (`window.ANALYSIS`), `sources.js` - analysed source files (loaded on demand); generated
* `analyzer/` - the Python scripts that produce the data (own PHP lexer + metric/smell detectors)

## Regenerate / other checkout

```
SRC_ROOT=/path/to/repo-checkout python3 code-smell-explorer/analyzer/build.py [output-folder]
```
`SRC_ROOT` defaults to the repository root. The 56 analysed files are listed in `analyzer/corpus.py` (`FILES`);
add new classes there (and a traceability note in `analyzer/docs.py`) when the sequence documents start referencing them.
