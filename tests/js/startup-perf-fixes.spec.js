import { readFileSync } from "fs";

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
for (const src of [
  "../lang/en.js",
  "../js/browser.js",
  "../js/common.js",
  "../js/objects.js",
  "../js/rtorrent.js",
]) {
  const el = document.createElement("script");
  el.textContent = readFileSync(src, { encoding: "utf-8" });
  document.head.appendChild(el);
}

describe("startup script loading, dialog DnD, timezone cookie, and early-fetch transport", () => {
  beforeEach(() => {
    document.body.innerHTML = '<div id="dialog-container"></div><div id="modalbg"></div>';
    window.__earlyFetch = undefined;
    sessionStorage.clear();
    localStorage.clear();
  });

  it("attaches the DnD handler in theDialogManager.make() before the dialog is first shown", () => {
    window.theDialogManager.make("dlgDndAtMake", "Title", window.$("<div>body</div>"));
    const dnd = window.$("#dlgDndAtMake").data("dnd");
    expect(dnd).toBeDefined();
    expect(dnd.options).toBeDefined();
    dnd.options.onRun = () => {};
  });

  it("loads jquery.flot.js before webui.js and loads bootstrap.bundle.min.js from index.html", () => {
    const doc = new DOMParser().parseFromString(readFileSync("../index.html", "utf-8"), "text/html");
    const srcs = [...doc.querySelectorAll("script[src]")].map((s) => s.getAttribute("src").split("?")[0]);
    const flot = srcs.indexOf("./js/jquery.flot.js");
    expect(flot).toBeGreaterThan(srcs.indexOf("./js/jquery.js"));
    expect(flot).toBeLessThan(srcs.indexOf("./js/webui.js"));
    expect(srcs).toContain("./js/bootstrap.bundle.min.js");
  });

  it("sets browser_timezone cookie before early fetches, sends X-Requested-With, and skips httprpc POST without stored body", async () => {
    const html = readFileSync("../index.html", "utf-8");
    const doc = new DOMParser().parseFromString(html, "text/html");
    const inline = [...doc.head.querySelectorAll("script:not([src]):not([type=module])")].map((s) => s.textContent);

    const calls = [];
    const origFetch = window.fetch;
    window.fetch = jest.fn((url, init) => {
      calls.push({ url: String(url), init, cookie: document.cookie });
      return Promise.reject(new TypeError("Failed to fetch"));
    });
    try {
      for (const code of inline) window.eval(code);
      expect(calls.length).toBe(2);
      for (const c of calls) {
        expect(c.cookie).toMatch(/(^|; )browser_timezone=[^;]+/);
        expect(c.init.headers["X-Requested-With"]).toBe("XMLHttpRequest");
      }
      expect(calls.some((c) => c.url.includes("httprpc"))).toBe(false);
      // Network rejections are caught cleanly rather than left unhandled
      await expect(window.__earlyFetch["php/getsettings.php"]).resolves.toBeNull();
      await expect(window.__earlyFetch["php/getplugins.php"]).resolves.toBeNull();

      // With a stored list body, the speculative httprpc POST is started
      calls.length = 0;
      sessionStorage.setItem("rutorrent_list_body", "mode=list&cmd=d.custom%3Dseedingtime");
      for (const code of inline) window.eval(code);
      expect(calls.length).toBe(3);
      const postCall = calls.find((c) => c.url.includes("plugins/httprpc/action.php"));
      expect(postCall).toBeDefined();
      expect(postCall.init.method).toBe("POST");
      expect(postCall.init.body).toBe("mode=list&cmd=d.custom%3Dseedingtime");
      expect(postCall.init.headers["X-Requested-With"]).toBe("XMLHttpRequest");
      await expect(window.__earlyFetch["POST:plugins/httprpc/action.php"].rawText).resolves.toBeNull();
    } finally {
      window.fetch = origFetch;
    }
  });

  it("consumes matching early GET/POST entries, aborts mismatched POSTs, and surfaces parse/network errors", async () => {
    window.__earlyFetch = {
      "php/getsettings.php": Promise.resolve({
        ok: true,
        status: 200,
        statusText: "OK",
        text: '{"webui.fls.view":1}',
        hdrs: "content-type: application/json\r\n",
      }),
    };

    const settings = await window.$.ajax({
      url: "php/getsettings.php",
      type: "GET",
      dataType: "json",
      async: true,
    });
    expect(settings).toEqual({ "webui.fls.view": 1 });
    expect(window.__earlyFetch["php/getsettings.php"]).toBeUndefined();

    // Invalid JSON produces parsererror with responseText preserved
    window.__earlyFetch = {
      "php/getsettings.php": Promise.resolve({
        ok: true,
        status: 200,
        statusText: "OK",
        text: '{"broken":',
        hdrs: "content-type: application/json\r\n",
      }),
    };
    const parseResult = await new Promise((resolve) => {
      window.$.ajax({
        url: "php/getsettings.php",
        type: "GET",
        dataType: "json",
        async: true,
        error: (jqXHR, textStatus) => resolve({ textStatus, responseText: jqXHR.responseText }),
      });
    });
    expect(parseResult.textStatus).toBe("parsererror");
    expect(parseResult.responseText).toBe('{"broken":');

    // Network failure (null) produces error
    window.__earlyFetch = {
      "php/getsettings.php": Promise.resolve(null),
    };
    const netResult = await new Promise((resolve) => {
      window.$.ajax({
        url: "php/getsettings.php",
        type: "GET",
        dataType: "json",
        async: true,
        error: (_jqXHR, textStatus) => resolve(textStatus),
      });
    });
    expect(netResult).toBe("error");

    // Matching POST body consumes the prefetched entry
    window.__earlyFetch = {
      "POST:plugins/httprpc/action.php": {
        body: "mode=list",
        abort: { abort: jest.fn() },
        rawText: Promise.resolve({
          ok: true,
          status: 200,
          statusText: "OK",
          text: '{"t":{},"cid":1}',
          hdrs: "content-type: application/json\r\n",
        }),
      },
    };
    const listData = await window.$.ajax({
      url: "plugins/httprpc/action.php",
      type: "POST",
      dataType: "json",
      data: "mode=list",
      async: true,
    });
    expect(listData).toEqual({ t: {}, cid: 1 });

    // Mismatched POST body aborts the prefetched entry and does NOT serve it
    const abortFn = jest.fn();
    window.__earlyFetch = {
      "POST:plugins/httprpc/action.php": {
        body: "mode=list",
        abort: { abort: abortFn },
        rawText: Promise.resolve({
          ok: true,
          status: 200,
          statusText: "OK",
          text: '{"stale":true}',
          hdrs: "content-type: application/json\r\n",
        }),
      },
    };
    let fellThrough = false;
    window.$.ajaxTransport("json", function (options) {
      if (options.url === "plugins/httprpc/action.php" && options.data === "mode=list&cmd=extra") {
        fellThrough = true;
        return {
          send: (_h, complete) => complete(200, "OK", { json: { fresh: true } }, ""),
          abort: () => {},
        };
      }
    });
    const freshData = await window.$.ajax({
      url: "plugins/httprpc/action.php",
      type: "POST",
      dataType: "json",
      data: "mode=list&cmd=extra",
      async: true,
    });
    expect(abortFn).toHaveBeenCalledTimes(1);
    expect(fellThrough).toBe(true);
    expect(freshData).toEqual({ fresh: true });
  });
});
