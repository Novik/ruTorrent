import { readFileSync } from "fs";
import { BackgroundTask } from "../../js/backgroundtask.js";
import { CategoryList } from "../../js/category-list.js";
import { CategoryListStatistic, PanelLabelSelection } from "../../js/panel.js";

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

describe("theWebUI ingestion, status icon cache, and resizeGraph behavior", () => {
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
    document.body.insertAdjacentHTML("beforeend", '<div id="tdcont"></div>');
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

  it("returns distinct cached [icon, status] pairs for each torrent state", () => {
    const s = window.dStatus;
    expect(window.theWebUI.getStatusIcon({ state: s.started, done: 500, dl: 10, ul: 0 })).toEqual([
      "Status_Down",
      "Downloading",
    ]);
    expect(window.theWebUI.getStatusIcon({ state: s.started, done: 1000, dl: 0, ul: 10 })).toEqual([
      "Status_Up",
      "Seeding",
    ]);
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
});

describe("category-list element sync label reordering", () => {
  it("reorders and removes labels in the DOM when label order changes", () => {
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
    const idsInDom = () =>
      [...document.getElementById("plabel").querySelectorAll(":scope > panel-label")].map((el) => el.id);

    catlist.sync(
      { plabel: new Map([["l1", { text: "A" }], ["l2", { text: "B" }], ["l3", { text: "C" }]]) },
      { plabel: { text: "Labels" } }
    );
    expect(idsInDom()).toEqual(["l1", "l2", "l3"]);

    catlist.sync(
      { plabel: new Map([["l3", { text: "C" }], ["l1", { text: "A" }], ["l2", { text: "B" }]]) },
      { plabel: { text: "Labels" } }
    );
    expect(idsInDom()).toEqual(["l3", "l1", "l2"]);

    catlist.sync(
      { plabel: new Map([["l2", { text: "B" }], ["l3", { text: "C" }]]) },
      { plabel: { text: "Labels" } }
    );
    expect(idsInDom()).toEqual(["l2", "l3"]);
  });
});
