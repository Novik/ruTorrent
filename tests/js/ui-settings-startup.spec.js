import { readFileSync } from "fs";

window.$ = require("jquery");

function loadScript(code) {
  const script = document.createElement("script");
  script.textContent = code;
  document.head.appendChild(script);
  script.remove();
}

for (const file of ["../lang/en.js", "../js/common.js", "../js/rtorrent.js"]) {
  loadScript(readFileSync(file, "utf-8"));
}
const ajax = window.Ajax;

const webui = readFileSync("../js/webui.js", "utf-8").replace(
  /\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/,
  "",
);

let settingsRequests;
let pluginRequests;

$.ajaxTransport("+*", (options) => {
  if (!options.url.includes("getsettings.php"))
    return undefined;
  const abort = jest.fn();
  return {
    send(headers, complete) {
      settingsRequests.push({
        async: options.async,
        abort,
        succeed: () => complete(200, "OK", { text: '{"webui.trt.colwidth":[321]}' }),
        fail: () => complete(502, "Bad Gateway", { text: "Bad Gateway" }),
      });
    },
    abort,
  };
});

beforeEach(() => {
  jest.useFakeTimers();
  document.body.innerHTML = '<div id="List"></div><input id="query"><button id="query_clear"></button>';
  Object.assign(window, {
    theFormatter: {},
    TYPE_STRING: "string",
    TYPE_NUMBER: "number",
    TYPE_PROGRESS: "progress",
    TYPE_PEERS: "peers",
    TYPE_SEEDS: "seeds",
    ALIGN_RIGHT: "right",
    dxSTable: function () { this.create = jest.fn(); },
    rSpeedGraph: function () {},
    Timer: function () {},
    GetActiveLanguage: () => "en",
    correctContent: jest.fn(),
    theDialogManager: { setEffects: jest.fn() },
    thePlugins: { isInstalled: () => false, list: {} },
    theSearchEngines: { current: -1 },
  });
  loadScript(webui);
  Object.assign(theWebUI, {
    categoryList: { config: jest.fn(), setQuickSearch: jest.fn() },
    systemInfo: { rTorrent: { started: true } },
  });
  for (const method of ["setStatusUpdate", "catchErrors", "updateServerTime", "loadSettings",
    "assignEvents", "resize", "update", "error", "timeout"]) {
    jest.spyOn(theWebUI, method).mockImplementation(() => {});
  }
  jest.spyOn(theTabs, "show").mockImplementation(() => {});

  settingsRequests = [];
  pluginRequests = [];
  window.Ajax = (url, async, complete, ...args) => {
    if (url.endsWith("?action=getplugins")) {
      const [callback, owner] = complete;
      pluginRequests.push(() => callback.call(owner));
      return;
    }
    return ajax(url, async, complete, ...args);
  };
  theWebUI.init();
});

afterEach(() => {
  window.Ajax = ajax;
  jest.clearAllTimers();
  jest.useRealTimers();
  jest.restoreAllMocks();
});

function expectTableCreatedOnce() {
  const torrentTable = theWebUI.getTable("trt");
  expect(torrentTable.create).toHaveBeenCalledTimes(1);
  expect(torrentTable.create).toHaveBeenCalledWith(
    document.getElementById("List"),
    expect.arrayContaining([expect.objectContaining({ id: "name", width: 321 })]),
    "trt",
  );
  expect(theWebUI.assignEvents).toHaveBeenCalledTimes(1);
  expect(theWebUI.update).toHaveBeenCalledTimes(1);
}

test("applies settings from the first request and waits for plugins", () => {
  expect(settingsRequests).toHaveLength(1);
  expect(pluginRequests).toHaveLength(1);
  settingsRequests[0].succeed();
  expect(theWebUI.getTable("trt").create).not.toHaveBeenCalled();
  pluginRequests[0]();
  expectTableCreatedOnce();
  jest.advanceTimersByTime(20000);
  expect(settingsRequests).toHaveLength(1);
});

test("retries a failed startup request and creates the tables with the saved settings", () => {
  expect(settingsRequests[0].async).toBe(true);
  settingsRequests[0].fail();
  pluginRequests[0]();
  expect(settingsRequests).toHaveLength(1);
  expect(theWebUI.getTable("trt").create).not.toHaveBeenCalled();

  jest.advanceTimersByTime(999);
  expect(settingsRequests).toHaveLength(1);
  jest.advanceTimersByTime(1);
  expect(settingsRequests).toHaveLength(2);
  expect(settingsRequests[1].async).toBe(true);
  settingsRequests[1].succeed();
  expectTableCreatedOnce();
  jest.advanceTimersByTime(20000);
  expect(settingsRequests).toHaveLength(2);
  expect(theWebUI.error).not.toHaveBeenCalled();
});

test("reports the final failure after three attempts and stops", () => {
  pluginRequests[0]();
  for (let attempt = 0; attempt < 2; ++attempt) {
    expect(settingsRequests).toHaveLength(attempt + 1);
    settingsRequests[attempt].fail();
    expect(theWebUI.error).not.toHaveBeenCalled();
    jest.advanceTimersByTime(1000);
  }
  expect(settingsRequests).toHaveLength(3);
  settingsRequests[2].fail();
  jest.advanceTimersByTime(20000);
  expect(settingsRequests).toHaveLength(3);
  expect(theWebUI.error).toHaveBeenCalledTimes(1);
  expect(theWebUI.error).toHaveBeenCalledWith("502 [error,getuisettings]", "Bad Gateway", null);
  expect(theWebUI.getTable("trt").create).not.toHaveBeenCalled();
  expect(theWebUI.update).not.toHaveBeenCalled();
});

test("accepts a successful startup response after eleven seconds", () => {
  pluginRequests[0]();
  jest.advanceTimersByTime(11000);
  expect(settingsRequests).toHaveLength(1);
  expect(settingsRequests[0].abort).not.toHaveBeenCalled();
  expect(theWebUI.getTable("trt").create).not.toHaveBeenCalled();
  settingsRequests[0].succeed();
  expectTableCreatedOnce();
  expect(theWebUI.timeout).not.toHaveBeenCalled();
  expect(theWebUI.error).not.toHaveBeenCalled();
});
