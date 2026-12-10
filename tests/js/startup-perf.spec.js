import { readFileSync } from "fs";
import vm from "vm";

window.$ = window.jQuery = require("jquery");
window.ResizeObserver = class {
  observe() {}
  unobserve() {}
  disconnect() {}
};
window.theWebUI = {
  version: "5.3.28",
  activeView: "gcont",
  settings: { "webui.speedgraph.max_seconds": 600 },
};
for (const src of ["../lang/en.js", "../js/browser.js", "../js/common.js", "../js/objects.js", "../js/graph.js"]) {
  const el = document.createElement("script");
  el.textContent = readFileSync(src, { encoding: "utf-8" });
  document.head.appendChild(el);
}

describe("startup loading, lazy dialogs, and deferred graph optimizations", () => {
  beforeEach(() => {
    document.body.innerHTML = '<div id="dialog-container"></div><div id="modalbg"></div><div id="Speed"></div>';
    window.theWebUI.activeView = "gcont";
  });

  it("defers lazy dialogs in theDialogManager until first show/toggle/ensure", () => {
    const factory = jest.fn(() => {
      window.theDialogManager.make("dlgTestLazy", "Lazy Title", window.$("<div>hello</div>"), false);
    });
    window.theDialogManager.registerLazy("dlgTestLazy", factory);

    expect(factory).not.toHaveBeenCalled();
    expect(document.getElementById("dlgTestLazy")).toBeNull();

    window.theDialogManager.show("dlgTestLazy");
    expect(factory).toHaveBeenCalledTimes(1);
    expect(document.getElementById("dlgTestLazy")).not.toBeNull();

    // Second show does not rebuild
    window.theDialogManager.show("dlgTestLazy");
    expect(factory).toHaveBeenCalledTimes(1);
  });

  it("reuses preloaded English theUILang in loadUILang without re-fetching en.js", () => {
    const requested = [];
    const context = vm.createContext({
      theUILang: { Downloads: "Downloads", OnlyEn: "English" },
      navigator: { language: "en-US" },
      document: {
        cookie: "",
        readyState: "complete",
        documentElement: { setAttribute() {} },
        querySelectorAll: () => [],
        createElement: () => ({}),
        head: {
          appendChild(el) {
            requested.push(el.src);
            if (el.src.includes("/fr.js")) {
              context.theUILang = { Downloads: "Téléchargements" };
            }
            el.onload();
          },
        },
      },
    });
    const src = readFileSync("../lang/langs.js", "utf8").replace(/^\uFEFF/, "");
    vm.runInContext(src, context, { filename: "lang/langs.js" });

    let called = 0;
    context.loadUILang(() => called++);
    expect(called).toBe(1);
    expect(requested).toEqual([]);

    // Non-English merges on top of preloaded English without fetching en.js again
    context.navigator = { language: "fr-FR" };
    context.loadUILang(() => called++);
    expect(called).toBe(2);
    expect(requested).toHaveLength(1);
    expect(requested[0]).toContain("/fr.js");
    expect(context.theUILang).toEqual({ Downloads: "Téléchargements", OnlyEn: "English" });
  });

  it("defers $.plot() creation in rGraph.create() when the tab is not active", () => {
    const plotSpy = jest.fn(() => ({
      getAxes: () => ({}),
      getOptions: () => ({}),
      getPlaceholder: () => window.$("#Speed"),
      setData: jest.fn(),
      setupGrid: jest.fn(),
      draw: jest.fn(),
      resize: jest.fn(),
    }));
    window.$.plot = plotSpy;

    const graph = new rGraph();
    graph.datasets = [{ label: "speed_test_dl", labelTranslation: "DL", data: [], color: "#1C8DFF" }];
    graph.create(window.$("#Speed"), "Speed");
    expect(plotSpy).not.toHaveBeenCalled();

    window.theWebUI.activeView = "Speed";
    graph.update();
    expect(plotSpy).toHaveBeenCalledTimes(1);
  });

  it("computes window.scrollbarWidth lazily via a getter instead of on document ready", () => {
    const desc = Object.getOwnPropertyDescriptor(window, "scrollbarWidth");
    expect(typeof desc?.get).toBe("function");
    expect(typeof window.scrollbarWidth).toBe("number");
  });
});
