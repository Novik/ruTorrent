import { readFileSync } from "fs";
import { BackgroundTask } from "../../js/backgroundtask.js";
import { CategoryList } from "../../js/category-list.js";
import { CategoryListStatistic, PanelLabelSelection } from "../../js/panel.js";

describe("BackgroundTask large-batch scaling", () => {
  it("processes 150,000 items via map/forEach without stack overflow or O(N^2) shifting", async () => {
    const task = new BackgroundTask();
    const inputs = new Array(150000);
    for (let i = 0; i < inputs.length; i++) inputs[i] = i;

    let sum = 0;
    await task.forEach(inputs, (v) => { sum += v; }).run(true);
    expect(sum).toBe((149999 * 150000) / 2);

    const doubled = await task.reset().map([1, 2, 3], (v) => v * 2).run(true);
    expect(doubled).toEqual([2, 4, 6]);
  });
});

describe("CategoryList panelClosed and filter matcher optimizations", () => {
  it("treats unset closed_panels entries as false so initial sync does not trigger saves", () => {
    const onConfigChangeFn = jest.fn();
    const list = new CategoryList({
      panelAttribs: { pview: {}, pstate: {}, plabel: {}, psearch: {} },
      panelLabelAttribs: {
        pview: new Map([["pview_all", { text: "All" }]]),
        pstate: new Map([["pstate_all", { text: "All" }]]),
        plabel: new Map([["plabel_all", { text: "All" }]]),
        psearch: new Map([["psearch_all", { text: "All" }]]),
      },
      syncFn: jest.fn(),
      onSelectionChangeFn: jest.fn(),
      borrowTorrentsFn: () => ({}),
      onConfigChangeFn,
      byteSizeToStringFn: (s) => `${s} B`,
      renameViewDialogFn: jest.fn(),
      dStatus: { started: 1, paused: 2, checking: 4, hashing: 8, error: 16 },
      theUILang: { NewView: "New" },
    });

    list.config({
      "webui.closed_panels": {},
      "webui.category_panels": ["pview", "pstate", "plabel", "psearch"],
      "webui.open_tegs.last": [],
      "webui.open_tegs.keep": 0,
      "webui.selected_labels.keep": 0,
      "webui.selected_labels.last": {},
      "webui.selected_labels.views": [],
    });

    expect(list.panelClosed("pstate")).toBe(false);
    list.setPanelClosed("pstate", false, true);
    expect(onConfigChangeFn).not.toHaveBeenCalled();

    list.setPanelClosed("pstate", true, true);
    expect(onConfigChangeFn).toHaveBeenCalledTimes(1);
    expect(list.panelClosed("pstate")).toBe(true);
  });

  it("builds a pre-bound filter matcher matching selected() for empty, single, and multi-panel selections", () => {
    const stat = CategoryListStatistic.from("pview", [], {
      pstate: [(_, t) => [t.done === 1000 ? "com" : "dls"]],
      plabel: [(_, t) => [t.label ? `lbl_${t.label}` : "nlb"]],
    });
    const torrents = {
      h1: { done: 1000, label: "linux", size: 10, ul: 0, dl: 0 },
      h2: { done: 500, label: "linux", size: 20, ul: 0, dl: 0 },
      h3: { done: 1000, label: "movies", size: 30, ul: 0, dl: 0 },
      h4: { done: 500, label: "", size: 40, ul: 0, dl: 0 },
    };
    for (const [h, t] of Object.entries(torrents)) stat.scan(h, t);

    const sel = PanelLabelSelection.fromConfig({}, ["pstate", "plabel"]);
    expect(stat.buildFilterMatcher(sel)).toBeNull();

    sel.select("pstate", ["com"]);
    const m1 = stat.buildFilterMatcher(sel);
    expect(typeof m1).toBe("function");
    for (const h of Object.keys(torrents)) {
      expect(m1(h)).toBe(stat.selected(h, sel));
    }

    sel.select("plabel", ["lbl_linux"]);
    const m2 = stat.buildFilterMatcher(sel);
    for (const h of Object.keys(torrents)) {
      expect(m2(h)).toBe(stat.selected(h, sel));
    }
    expect(m2("h1")).toBe(true);
    expect(m2("h3")).toBe(false);
  });
});

describe("theWebUI.getAllTrackers bulk query", () => {
  it("omits individual hashes when httprpc is installed and more than 50 hashes are requested", () => {
    window.$ = window.jQuery = require("jquery");
    window.theUILang = {};
    window.dxSTable = function () {};
    window.rSpeedGraph = function () {};
    window.Timer = function () {};
    window.theFormatter = { torrents() {}, files() {}, trackers() {}, peers() {}, plugins() {} };
    window.TYPE_STRING = 0;
    window.TYPE_NUMBER = 3;
    window.TYPE_PROGRESS = 5;
    window.TYPE_PEERS = 6;
    window.TYPE_SEEDS = 7;
    window.ALIGN_RIGHT = 3;
    window.thePlugins = { isInstalled: (name) => name === "httprpc" };

    const code = readFileSync("../js/webui.js", { encoding: "utf-8" }).replace(
      /\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/,
      ""
    );
    const script = document.createElement("script");
    script.textContent = code;
    document.body.appendChild(script);

    const reqSpy = jest.fn();
    window.theWebUI.request = reqSpy;
    const hashes = Array.from({ length: 100 }, (_, i) => String(i).padStart(40, "0"));
    window.theWebUI.getAllTrackers(hashes);

    expect(reqSpy).toHaveBeenCalledTimes(1);
    expect(reqSpy.mock.calls[0][0]).toBe("?action=getalltrackers");
  });
});
