import { readFileSync } from "fs";
import { BackgroundTask } from "../../js/backgroundtask.js";
import { CategoryList } from "../../js/category-list.js";
import {
  CategoryListStatistic,
  PanelLabelSelection,
} from "../../js/panel.js";

describe("BackgroundTask large-batch scaling and reset semantics", () => {
  beforeAll(() => {
    window.requestIdleCallback = (cb) =>
      setTimeout(() => cb({ didTimeout: false, timeRemaining: () => 50 }), 0);
    window.cancelIdleCallback = (id) => clearTimeout(id);
  });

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

  it("executes mixed enqueued functions, forEach, and map batches in FIFO order", async () => {
    const task = new BackgroundTask();
    const log = [];
    const out = await task
      .enqueueFunc((x) => { log.push("f:" + x); return x; }, 1)
      .forEach(["a", "b"], (x, i) => { log.push(`fe:${i}:${x}`); })
      .map([10, 20], (x, idx) => { log.push(`m:${idx}:${x}`); return x + 1; })
      .enqueue([(x) => { log.push("e:" + x); return x; }, 99])
      .run();
    expect(log).toEqual(["f:1", "fe:0:a", "fe:1:b", "m:1:10", "m:2:20", "e:99"]);
    expect(out).toEqual([1, 11, 21, 99]);
  });

  it("stops the old queue and runs the new one when a step calls reset() and run()", async () => {
    const task = new BackgroundTask();
    const log = [];
    let inner;
    const outer = task
      .enqueueFunc(() => {
        log.push("s1");
        task.reset("inner");
        inner = task
          .enqueueFunc(() => log.push("n1"))
          .forEach(["a", "b"], (x) => log.push("n" + x))
          .run();
      })
      .enqueueFunc(() => log.push("s2"))
      .map([1, 2], (x) => log.push("m" + x))
      .run();
    await expect(outer).rejects.toBe("inner");
    await inner;
    await new Promise((r) => setTimeout(r, 20));
    expect(log).toEqual(["s1", "n1", "na", "nb"]);
  });

  it("stops a batch immediately at the item that called reset()", async () => {
    const task = new BackgroundTask();
    const log = [];
    const outer = task
      .forEach([1, 2, 3], (x) => {
        log.push(x);
        if (x === 2) task.reset("stop");
      })
      .run();
    await expect(outer).rejects.toBe("stop");
    expect(log).toEqual([1, 2]);
  });

  it("does not run steps enqueued after reset() until run() is called", async () => {
    const task = new BackgroundTask();
    const log = [];
    const outer = task
      .enqueueFunc(() => {
        log.push("old");
        task.reset("paused");
        task.enqueueFunc(() => log.push("deferred"));
      })
      .enqueueFunc(() => log.push("skipped"))
      .run();
    await expect(outer).rejects.toBe("paused");
    await new Promise((r) => setTimeout(r, 20));
    expect(log).toEqual(["old"]);

    await task.run();
    expect(log).toEqual(["old", "deferred"]);
  });

  it("does not reject the replacement run if a step throws after calling reset()", async () => {
    const task = new BackgroundTask();
    let inner;
    const outer = task
      .enqueueFunc(() => {
        task.reset("replaced");
        inner = task.enqueueFunc(() => "ok").run();
        throw new Error("after-reset");
      })
      .run();
    await expect(outer).rejects.toBe("replaced");
    await expect(inner).resolves.toEqual(["ok"]);
  });
});

describe("CategoryList panelClosed, getLabelIds isolation, and filter matcher optimizations", () => {
  it("treats unset closed_panels entries as false and fires config saves when panel state changes", () => {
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

    list.setPanelClosed("pstate", false, true);
    expect(onConfigChangeFn).toHaveBeenCalledTimes(2);
    expect(list.panelClosed("pstate")).toBe(false);
  });

  it("returns a fresh copy from CategoryPanelStatistic.getLabelIds so caller mutation cannot corrupt shared buffers", () => {
    const shared = [];
    const stat = CategoryListStatistic.from("pview", [], {
      pstate: [(_hash, torrent) => {
        shared.length = 0;
        shared.push(torrent.done === 1000 ? "com" : "dls");
        return shared;
      }],
    });
    const panel = stat._panels.pstate;

    const first = panel.getLabelIds("h1", { done: 1000 });
    expect(first).toEqual(["com"]);
    first.push("mutated");
    expect(shared).toEqual(["com"]);

    const second = panel.getLabelIds("h2", { done: 500 });
    expect(second).toEqual(["dls"]);
    expect(first).toEqual(["com", "mutated"]);
  });
  it("returns a copy, never the getLabelIdsFn array, when a label rule exists, whether it matches or not", () => {
    let base = null;
    const stat = CategoryListStatistic.from("pview", [], {
      ptracker: [
        () => {
          base = ["tracker_a", "tracker_b"];
          return base;
        },
        { tracker_error: (_hash, torrent) => torrent.error === true },
      ],
    });
    const panel = stat._panels.ptracker;

    const matched = panel.getLabelIds("h1", { error: true });
    expect(matched).toEqual(["tracker_a", "tracker_b", "tracker_error"]);
    expect(matched).not.toBe(base);
    expect(base).toEqual(["tracker_a", "tracker_b"]);

    const unmatched = panel.getLabelIds("h2", { error: false });
    expect(unmatched).toEqual(["tracker_a", "tracker_b"]);
    expect(unmatched).not.toBe(base);
    unmatched.push("caller_added");
    expect(base).toEqual(["tracker_a", "tracker_b"]);
  });

  it("builds a pre-bound filter matcher matching selected() for empty, single, multi-panel, and missing buckets", () => {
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

    // Selected label whose bucket is absent/empty must reject every torrent
    sel.select("plabel", ["lbl_nonexistent"]);
    const mEmpty = stat.buildFilterMatcher(sel);
    expect(typeof mEmpty).toBe("function");
    for (const h of Object.keys(torrents)) {
      expect(mEmpty(h)).toBe(false);
    }
  });
});

describe("theWebUI ingestion, status icon cache, view sizes, settings, and resizeGraph behavior", () => {
  beforeAll(() => {
    window.$ = window.jQuery = require("jquery");
    window.theUILang = {
      Seeding: "Seeding",
      Downloading: "Downloading",
      Pausing: "Paused",
      Checking: "Checking",
      Hashing: "Queued",
      Finished: "Finished",
      Stopped: "Stopped",
      PartialSeed: "Partial",
    };
    window.dStatus = { started: 1, paused: 2, checking: 4, hashing: 8, error: 16 };
    window.iv = (val) => {
      const v = val == null ? 0 : parseInt(val + "");
      return isNaN(v) ? 0 : v;
    };
    window.$type = (obj) => {
      if (obj === undefined || obj === null) return false;
      return typeof obj;
    };
    window.$$ = (id) => document.getElementById(id);
    window.GetActiveLanguage = () => "en";
    window.theSearchEngines = { set() {} };
    window.theTabs = { init() {}, show() {}, onShow() {} };
    window.theDialogManager = { setHandler() {}, addHandler() {}, setEffects() {}, visible: [] };
    window.thePlugins = { isInstalled: (name) => name === "httprpc", list: {} };
    window.$.fn.mouseclick = function () { return this; };
    window.theConverter = { bytes: (n) => `${n} B` };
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
    document.body.insertAdjacentHTML(
      "beforeend",
      '<div id="tdcont"></div><span id="viewrows"></span><span id="viewrows_size"></span><input id="query" />'
    );
  });

  it("omits individual hashes when httprpc is installed and more than 50 hashes are requested", () => {
    const reqSpy = jest.fn();
    window.theWebUI.request = reqSpy;
    const hashes = Array.from({ length: 100 }, (_, i) => String(i).padStart(40, "0"));
    window.theWebUI.getAllTrackers(hashes);

    expect(reqSpy).toHaveBeenCalledTimes(1);
    expect(reqSpy.mock.calls[0][0]).toBe("?action=getalltrackers");
  });

  it("resizes the speed graph to #tdcont regardless of which details tab is active", () => {
    const resize = jest.fn();
    window.theWebUI.speedGraph = { resize };
    jest.spyOn(window.$.fn, "width").mockReturnValue(640);
    jest.spyOn(window.$.fn, "height").mockReturnValue(320);

    for (const view of ["lcont", "gcont", "FileList", "Speed"]) {
      resize.mockClear();
      window.theWebUI.activeView = view;
      window.theWebUI.resizeGraph();
      expect(resize).toHaveBeenCalledWith(640, 320);
    }
    jest.restoreAllMocks();
  });

  it("returns distinct cached [icon, status] pairs including Seeding vs PartialSeed sharing Status_Up", () => {
    const s = window.dStatus;
    expect(window.theWebUI.getStatusIcon({ state: s.started, done: 500, dl: 10, ul: 0 })).toEqual([
      "Status_Down",
      "Downloading",
    ]);
    expect(window.theWebUI.getStatusIcon({ state: s.started, done: 1000, dl: 0, ul: 10 })).toEqual([
      "Status_Up",
      "Seeding",
    ]);
    expect(
      window.theWebUI.getStatusIcon({ state: s.started, done: 500, partially_done: 1, dl: 0, ul: 10 })
    ).toEqual(["Status_Up", "Partial"]);
    expect(window.theWebUI.getStatusIcon({ state: s.started | s.error, done: 500, dl: 10, ul: 0 })).toEqual([
      "Status_Error_Down",
      "Downloading",
    ]);
    expect(window.theWebUI.getStatusIcon({ state: s.started | s.paused, done: 500, dl: 0, ul: 0 })).toEqual([
      "Status_Paused",
      "Paused",
    ]);
    expect(window.theWebUI.getStatusIcon({ state: 0, done: 1000, dl: 0, ul: 0 })).toEqual([
      "Status_Completed",
      "Finished",
    ]);
    expect(window.theWebUI.getStatusIcon({ state: 0, done: 200, dl: 0, ul: 0 })).toEqual([
      "Status_Incompleted",
      "Stopped",
    ]);
  });

  it("clears the sizeDecimalPlaces cache when settings change via addSettings()", () => {
    window.theWebUI.settings["webui.size_decimal_places.table.GiB"] = 1;
    window.theWebUI._sizeDecimalCache = null;
    expect(window.theWebUI.sizeDecimalPlaces("table", "GiB")).toBe(1);

    window.theWebUI.addSettings({ "webui.size_decimal_places.table.GiB": 3 });
    expect(window.theWebUI.sizeDecimalPlaces("table", "GiB")).toBe(3);
  });

  it("uses the selected bucket size (not total size) in updateViewRows() fast path", () => {
    const stat = CategoryListStatistic.from("pview", [], {
      pstate: [(_, t) => [t.done === 1000 ? "com" : "dls"]],
    });
    stat.scan("h1", { done: 1000, size: 100, ul: 0, dl: 0 });
    stat.scan("h2", { done: 500, size: 500, ul: 0, dl: 0 });
    const sel = PanelLabelSelection.fromConfig({}, ["pstate"]);
    sel.select("pstate", ["com"]);

    const fakeTable = { viewRows: 1, rows: 2 };
    const origGetTable = window.theWebUI.getTable;
    const origCatList = window.theWebUI.categoryList;
    try {
      window.theWebUI.getTable = (id) => (id === "trt" ? fakeTable : null);
      window.theWebUI.categoryList = { statistic: stat, selection: sel };
      window.theWebUI.updateViewRows(fakeTable);
      expect(document.getElementById("viewrows").textContent).toBe("1/2");
      expect(document.getElementById("viewrows_size").textContent).toBe("100 B");
    } finally {
      window.theWebUI.getTable = origGetTable;
      window.theWebUI.categoryList = origCatList;
    }
  });

  it("calls filterByLabel during addTorrents() when a selection is active on firstLoad", async () => {
    const stat = CategoryListStatistic.from("pview", [], {
      pstate: [(_, t) => [t.done === 1000 ? "com" : "dls"]],
    });
    const sel = PanelLabelSelection.fromConfig({}, ["pstate"]);
    sel.select("pstate", ["com"]);

    const fakeTable = {
      viewRows: 1,
      rows: 1,
      setLazy: jest.fn(),
      setRowById: jest.fn(),
      syncDOM: jest.fn(),
    };
    const filterSpy = jest.fn();
    const orig = {
      torrents: window.theWebUI.torrents,
      firstLoad: window.theWebUI.firstLoad,
      taskAddTorrents: window.theWebUI.taskAddTorrents,
      categoryList: window.theWebUI.categoryList,
      getTable: window.theWebUI.getTable,
      filterByLabel: window.theWebUI.filterByLabel,
      setSpeedValues: window.theWebUI.setSpeedValues,
      getAllTrackers: window.theWebUI.getAllTrackers,
      getTotal: window.theWebUI.getTotal,
      setInterval: window.theWebUI.setInterval,
      loadTorrents: window.theWebUI.loadTorrents,
    };
    try {
      window.theWebUI.torrents = {};
      window.theWebUI.systemInfo = { rTorrent: { started: true } };
      window.theWebUI.firstLoad = true;
      window.theWebUI.taskAddTorrents = new BackgroundTask();
      window.theWebUI.categoryList = {
        statistic: stat,
        selection: sel,
        newStatistic: () =>
          CategoryListStatistic.from("pview", [], {
            pstate: [(_, t) => [t.done === 1000 ? "com" : "dls"]],
          }),
        syncAfterScan: jest.fn(),
      };
      window.theWebUI.getTable = () => fakeTable;
      window.theWebUI.filterByLabel = filterSpy;
      window.theWebUI.setSpeedValues = jest.fn();
      window.theWebUI.getAllTrackers = jest.fn();
      window.theWebUI.getTotal = jest.fn();
      window.theWebUI.setInterval = jest.fn();
      window.theWebUI.loadTorrents = jest.fn();

      window.theWebUI.addTorrents({
        torrents: {
          h1: { state: 1, done: 500, size: 100, ul: 0, dl: 0, peers: 0, seeds: 0 },
        },
        labels: {},
      });
      await new Promise((r) => setTimeout(r, 20));
      expect(filterSpy).toHaveBeenCalledWith(fakeTable, "h1");
    } finally {
      Object.assign(window.theWebUI, orig);
    }
  });

  it("saves settings when table reverse sort direction changes and skips saving when unchanged", () => {
    const saveSpy = jest.fn();
    const origSave = window.theWebUI.save;
    const origTables = window.theWebUI.tables;
    const origGetTable = window.theWebUI.getTable;
    const origSpeedGraph = window.theWebUI.speedGraph;
    const origCatList = window.theWebUI.categoryList;
    const origResize = window.theWebUI.resize;
    const origUpdate = window.theWebUI.update;
    const origQuickSearch = window.theWebUI.updateQuickSearch;
    const origConfigured = window.theWebUI.configured;
    try {
      const trtObj = {
        prefix: "trt",
        sortId: "name",
        reverse: 0,
        sortId2: "",
        secRev: 0,
        create() {},
      };
      const flsObj = {
        prefix: "fls",
        create() {},
        getSortFunc: () => () => 0,
      };
      window.theWebUI.save = saveSpy;
      window.theWebUI.configured = false;
      window.theWebUI.categoryList = { config() {} };
      window.theWebUI.resize = () => {};
      window.theWebUI.update = () => {};
      window.theWebUI.updateQuickSearch = () => {};
      window.theWebUI.tables = {
        trt: { obj: trtObj, columns: [], container: "List", format: () => [] },
      };
      window.theWebUI.getTable = (k) => (k === "fls" ? flsObj : (k === "trt" ? trtObj : null));
      window.theWebUI.speedGraph = { create() {} };
      window.theWebUI.settings["webui.trt.sindex"] = "name";
      window.theWebUI.settings["webui.trt.rev"] = 0;
      window.theWebUI.settings["webui.trt.sindex2"] = "";
      window.theWebUI.settings["webui.trt.rev2"] = 0;
      window.theWebUI.config({
        "webui.trt.sindex": "name",
        "webui.trt.rev": 0,
        "webui.trt.sindex2": "",
        "webui.trt.rev2": 0,
      });
      saveSpy.mockClear();

      trtObj.onsort();
      expect(saveSpy).not.toHaveBeenCalled();

      trtObj.reverse = 1;
      trtObj.onsort();
      expect(saveSpy).toHaveBeenCalledTimes(1);
    } finally {
      window.theWebUI.save = origSave;
      window.theWebUI.tables = origTables;
      window.theWebUI.getTable = origGetTable;
      window.theWebUI.speedGraph = origSpeedGraph;
      window.theWebUI.categoryList = origCatList;
      window.theWebUI.resize = origResize;
      window.theWebUI.update = origUpdate;
      window.theWebUI.updateQuickSearch = origQuickSearch;
      window.theWebUI.configured = origConfigured;
    }
  });
  it("saves settings once, after the debounce, when the category list changes panel order or closed state", () => {
    document.body.insertAdjacentHTML(
      "beforeend",
      '<div id="CatList"></div><button id="pview_save_view_button"></button>'
    );
    const catList = document.getElementById("CatList");
    catList.panelAttribs = { pview: {}, pstate: {}, plabel: {}, psearch: {} };
    catList.panelLabelAttribs = {
      pview: new Map([["pview_all", { text: "All" }]]),
      pstate: new Map([["pstate_all", { text: "All" }]]),
      plabel: new Map([["plabel_all", { text: "All" }]]),
      psearch: new Map([["psearch_all", { text: "All" }]]),
    };
    catList.sync = jest.fn();
    const panelClose = (panelId, closed) =>
      Object.assign(new Event("panel-close"), { panelId, closed });

    const origMake = window.theDialogManager.make;
    const origSave = window.theWebUI.save;
    window.theDialogManager.make = jest.fn();
    const save = jest.fn();
    window.theWebUI.save = save;
    jest.useFakeTimers();
    try {
      const list = window.createCategoryList({ CategoryList });

      // A stored panel order that lacks a panel is extended on load.
      list.config({
        "webui.closed_panels": {},
        "webui.category_panels": ["pview", "pstate", "psearch"],
        "webui.open_tegs.last": [],
        "webui.open_tegs.keep": 0,
        "webui.selected_labels.keep": 0,
        "webui.selected_labels.last": {},
        "webui.selected_labels.views": [],
      });
      expect(list.settings["webui.category_panels"]).toEqual(["pview", "pstate", "psearch", "plabel"]);
      expect(save).not.toHaveBeenCalled();
      jest.runOnlyPendingTimers();
      expect(save).toHaveBeenCalledTimes(1);
      expect(window.theWebUI._catSaveTimer).toBe(0);

      // Closing two panels in the same tick is written once.
      catList.dispatchEvent(panelClose("pstate", true));
      catList.dispatchEvent(panelClose("plabel", true));
      expect(list.panelClosed("pstate")).toBe(true);
      expect(list.panelClosed("plabel")).toBe(true);
      expect(save).toHaveBeenCalledTimes(1);
      jest.runOnlyPendingTimers();
      expect(save).toHaveBeenCalledTimes(2);

      // Repeating the current state is not a change and is not written.
      catList.dispatchEvent(panelClose("pstate", true));
      jest.runOnlyPendingTimers();
      expect(save).toHaveBeenCalledTimes(2);
    } finally {
      jest.useRealTimers();
      window.theDialogManager.make = origMake;
      window.theWebUI.save = origSave;
      window.theWebUI._catSaveTimer = 0;
      catList.remove();
      document.getElementById("pview_save_view_button").remove();
    }
  });
});

describe("category-list element sync label and panel reordering", () => {
  it("reorders and removes labels and updates panel order in the DOM when order changes", () => {
    document.body.innerHTML = `
      <template id="category-panel-template"><div part="heading"><span class="text"></span></div><slot name="content"></slot></template>
      <template id="panel-label-template"><div part="prefix"></div><div part="icon"></div><div part="text"></div><div part="count"></div><div part="separator"></div><div part="size"></div></template>
      <category-list id="catlist"></category-list>
    `;
    window.browser = { maybeSecondaryClick: () => false };
    for (const src of ["../js/custom-elements.js", "../js/category-list-elements.js"]) {
      const el = document.createElement("script");
      el.textContent = readFileSync(src, { encoding: "utf-8" });
      document.head.appendChild(el);
    }

    const catlist = document.getElementById("catlist");
    const labelIdsInDom = () =>
      [...document.getElementById("plabel").querySelectorAll(":scope > panel-label")].map((el) => el.id);
    const panelIdsInDom = () =>
      [...catlist.querySelectorAll(":scope > category-panel")].map((el) => el.id);

    catlist.sync(
      {
        pview: new Map([["v1", { text: "All" }]]),
        plabel: new Map([["l1", { text: "A" }], ["l2", { text: "B" }], ["l3", { text: "C" }]]),
        pstate: new Map([["s1", { text: "Down" }]]),
      },
      {
        pview: { text: "Views" },
        plabel: { text: "Labels" },
        pstate: { text: "State" },
      }
    );
    expect(labelIdsInDom()).toEqual(["l1", "l2", "l3"]);
    expect(panelIdsInDom()).toEqual(["pview", "plabel", "pstate"]);

    catlist.sync(
      {
        plabel: new Map([["l3", { text: "C" }], ["l1", { text: "A" }], ["l2", { text: "B" }]]),
        pstate: new Map([["s1", { text: "Down" }]]),
        pview: new Map([["v1", { text: "All" }]]),
      },
      {
        plabel: { text: "Labels" },
        pstate: { text: "State" },
        pview: { text: "Views" },
      }
    );
    expect(labelIdsInDom()).toEqual(["l3", "l1", "l2"]);
    expect(panelIdsInDom()).toEqual(["plabel", "pstate", "pview"]);

    catlist.sync(
      {
        plabel: new Map([["l2", { text: "B" }], ["l3", { text: "C" }]]),
      },
      {
        plabel: { text: "Labels" },
      }
    );
    expect(labelIdsInDom()).toEqual(["l2", "l3"]);
  });
});
