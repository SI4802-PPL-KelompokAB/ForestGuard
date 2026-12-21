(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;
  var RAW = "https://github.com/" + A.meta.repo + "/blob/" + A.meta.branch + "/";

  S.views.docs = function (root) {
    root.appendChild(el("h1", null, ["Architectural layers"]));
    root.appendChild(el("p", { class: "lead" }, [
      "Every PHP class, enum, and service under ",
      el("code", null, ["app/"]),
      " is grouped into one of four architectural layers."]));
    [
      ["CONTROLLER", "Controllers & Middleware (App\\Http\\Controllers, App\\Http\\Middleware)"],
      ["MODEL", "Models & Enums (App\\Models, App\\Enums)"],
      ["SERVICE", "Services & Exports (App\\Services, App\\Exports)"],
      ["SUPPORT", "Requests, Commands & Support (App\\Http\\Requests, App\\Console, App\\Support, App\\Providers, App\\View)"]
    ].forEach(function (d) {
      var list = A.classes.filter(function (c) { return c.docs.indexOf(d[0]) >= 0; });
      var cols = [
        { key: "name", label: "Class", render: function (c) { return S.classLink(c.fqcn); }, text: function (c) { return c.fqcn; } },
        { key: "note", label: "Role in the document", sortable: false, text: function (c) { return c.doc_notes[d[0]]; }, render: function (c) { return c.doc_notes[d[0]] || ""; } },
        { key: "also", label: "Also in", sortable: false, render: function (c) {
          var w = el("span"); c.docs.forEach(function (x) { if (x !== d[0]) w.appendChild(S.chip(x, "doc " + x)); }); return w; } },
        { key: "worst", label: "Worst", num: true, sortVal: function (c) { return -c.worst; }, render: function (c) { return S.badge(c.worst); } },
        { key: "risk", label: "Risk", num: true },
        { key: "sloc", label: "SLOC", num: true }
      ];
      root.appendChild(S.card(d[1] + " (" + list.length + " classes)", [S.table(cols, list, { sortKey: "risk", placeholder: "", csv: d[0] + "-classes.csv", limit: 100 })]));
    });
  };

  S.views.about = function (root) {
    var M = A.meta;
    root.appendChild(el("h1", null, ["About this analysis"]));
    root.appendChild(S.card("Scope", [el("ul", null, [
      el("li", null, ["Source: ", el("code", null, [M.repo]), ", branch ", el("code", null, [M.branch]), ", commit ", el("code", null, [M.commit.slice(0, 7)]), ", generated " + M.generated + "."]),
      el("li", null, [M.totals.classes + " classes in " + M.totals.files + " files, " + M.totals.sloc.toLocaleString() + " SLOC, " + M.totals.methods + " methods: all PHP classes, enums, services, models, controllers, requests, and helpers under ", el("code", null, ["app/"]), "."]),
      el("li", null, ["Method: a purpose-built PHP lexer/structure parser (no PHP runtime or parser library was available) computes the metrics; smell detectors follow Fowler & Beck, ", el("i", null, ["Refactoring"]), " ch. 3. Source and scripts are in the ", el("code", null, ["analyzer/"]), " folder."])])]));
    var rub = el("table", { class: "grid" }, [el("tr", null, [el("th", null, ["Priority"]), el("th", null, ["Meaning"]), el("th", null, ["Findings"])])]);
    [1, 2, 3, 4, 5].forEach(function (p) {
      rub.appendChild(el("tr", null, [el("td", null, [S.badge(p), " " + M.priority_legend[p].label]), el("td", null, [M.priority_legend[p].meaning]), el("td", { class: "num" }, [String(M.priority_totals[p])])]));
    });
    root.appendChild(S.card("Priority rubric (1 = urgent ... 5 = minor)", [rub, el("ol", null, [
      el("li", null, ["Each detector converts its measurement to a base priority with the tiers shown on the ", el("a", { href: "#/smells" }, ["smell pages"]), "."]),
      el("li", null, ["A class that is central (fan-in >= 8, or referenced by both documents) is raised one level (never from P3 or lower into P1)."]),
      el("li", null, ["Proxy detectors with low confidence cannot rank above P3; heuristic detectors cannot rank above P2. P1 is therefore reserved for directly measured, large-magnitude problems."]),
      el("li", null, ["Class risk score = sum of finding weights (P1 = 16, P2 = 8, P3 = 4, P4 = 2, P5 = 1); it only orders classes."])])]));
    root.appendChild(S.card("Limitations - read before acting on the numbers", [el("ul", null, [
      el("li", null, ["Static, single-snapshot analysis. Divergent Change and Shotgun Surgery really need change history; here they are proxies and labelled so. Incomplete Library Class, Mutable Data and Loops were not assessed."]),
      el("li", null, ["Beck & Fowler deliberately give no hard thresholds ('no set of metrics rivals informed human intuition'). Thresholds here are heuristics; review each finding before refactoring."]),
      el("li", null, ["Framework-convention code (Eloquent relationships, FormRequest rules(), ServiceProvider bindings) can inflate duplication or low-cohesion numbers; these are down-weighted by confidence caps but not removed."]),
      el("li", null, ["DIT includes Laravel ancestors taken from the known framework hierarchy (not read from the vendor folder). CBO/RFC are name-based approximations; dynamic calls, facades, and magic properties are partially invisible."]),
      el("li", null, ["Ca / afferent metrics only see the analysed classes under app/, not Blade views, routes, migrations, or tests."]),
      el("li", null, ["The parser handles PHP 7/8 classes and enums; unusual syntax or promoted constructor properties may be approximated."])])]));
    root.appendChild(S.card("Thresholds used for cell colouring", [el("p", null, Object.keys(M.thresholds).map(function (k) {
      return S.chip(k.toUpperCase() + " " + M.thresholds[k][0] + " / " + M.thresholds[k][1], "m"); }))]));
  };
})();
