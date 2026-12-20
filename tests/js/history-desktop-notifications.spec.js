import { readFileSync } from "fs";

// The real plugins/history/init.js, driven through the real desktop-notify.js
// and the real linked() from js/common.js. Only the browser's Notification
// constructor and the server round trips are stand-ins.

function loadScript(source) {
  const script = document.createElement("script");
  script.textContent = source;
  document.body.appendChild(script);
}

const constructed = [];
class FakeNotification {
  constructor(title, options) {
    constructed.push({ title, body: options && options.body });
  }
  addEventListener() {}
  close() {}
}
FakeNotification.permission = "granted";
FakeNotification.requestPermission = (cb) => cb(FakeNotification.permission);

let table;

beforeAll(() => {
  window.$ = require("jquery");
  window.Notification = FakeNotification;
  loadScript(readFileSync("../lang/en.js", "utf8"));
  loadScript(readFileSync("../js/common.js", "utf8"));
  loadScript(readFileSync("../plugins/history/desktop-notify.js", "utf8"));
});

function loadHistoryPlugin(history) {
  document.body.querySelectorAll("#st_history").forEach((el) => el.remove());
  constructed.length = 0;
  FakeNotification.permission = "granted";
  table = { clearRows: jest.fn(), addRowById: jest.fn(), refreshRows: jest.fn(), sortId: null };
  window.injectScript = (path, cb) => cb();
  window.rTorrentStub = function () {};
  window.dxSTable = function () {};
  window.theTabs = { onShow: jest.fn() };
  window.theRequestManager = { addRequest: jest.fn(), map: (s) => s };
  Object.assign(window.theUILang, {
    notifTip: { default: "default", granted: "granted", denied: "denied", false: "unsupported" },
    Enabled: "Enabled",
  });
  window.theWebUI = {
    addAndShowSettings: jest.fn(),
    setSettings: jest.fn(),
    request: jest.fn(),
    requestWithoutTimeout: jest.fn(),
    config: jest.fn(),
    createMenu: jest.fn(),
    getTable: () => table,
    getTrackerName: () => "",
    settings: { "webui.update_interval": 3000 },
    activeView: "lcont",
    history: Object.assign(
      { addition: 1, finish: 1, deletion: 1, limit: 300, autoclose: 1, closeinterval: 5,
        pushbullet_enabled: 0, pushbullet_addition: 0, pushbullet_finish: 0, pushbullet_deletion: 0,
        pushbullet_key: "" },
      history,
    ),
  };
  window.testPlugin = {
    enabled: true,
    allStuffLoaded: false,
    canChangeOptions: () => true,
    canChangeTabs: () => true,
    canChangeColumns: () => true,
    canChangeMenu: () => true,
    loadMainCSS: jest.fn(),
    loadLang: jest.fn(),
    attachPageToOptions: (page) => document.body.appendChild(page),
    markLoaded() { this.allStuffLoaded = true; },
  };
  loadScript(`(function () {
    var plugin = window.testPlugin;
    ${readFileSync("../plugins/history/init.js", "utf8")}
    plugin.onLangLoaded();
  })();`);
  return window.testPlugin;
}

const item = { action: 2, name: "Some Release", action_time: 1000, hash: "h1" };

beforeEach(() => jest.useFakeTimers());
afterEach(() => jest.useRealTimers());

test("the settings page shows the switch, cascades it and sends it", () => {
  loadHistoryPlugin({ desktop_enabled: 0 });
  theWebUI.addAndShowSettings();
  expect($("#not_enabled").prop("checked")).toBe(false);
  expect($("#not_autoclose").prop("disabled")).toBe(true);
  expect($("#not_closeinterval").prop("disabled")).toBe(true);
  expect(theWebUI.historyWasChanged()).toBe(false);

  $("#not_enabled").prop("checked", true).trigger("change");
  expect($("#not_autoclose").prop("disabled")).toBe(false);
  expect($("#not_closeinterval").prop("disabled")).toBe(false);
  expect(theWebUI.historyWasChanged()).toBe(true);
  const stub = new rTorrentStub();
  stub.sethistory();
  expect(stub.content).toContain("&desktop_enabled=1&");

  // Switched off, both dependants are greyed out, auto-close checked or not.
  $("#not_enabled").prop("checked", false).trigger("change");
  expect($("#not_autoclose").prop("disabled")).toBe(true);
  expect($("#not_closeinterval").prop("disabled")).toBe(true);
  $("#not_enabled").prop("checked", true).trigger("change");

  // Switching it back on keeps the interval tied to auto-close.
  $("#not_autoclose").prop("checked", false).trigger("change");
  $("#not_enabled").prop("checked", false).trigger("change");
  $("#not_enabled").prop("checked", true).trigger("change");
  expect($("#not_autoclose").prop("disabled")).toBe(false);
  expect($("#not_closeinterval").prop("disabled")).toBe(true);
  stub.sethistory();
  expect(stub.content).toContain("&desktop_enabled=1&");
  $("#not_enabled").prop("checked", false);
  stub.sethistory();
  expect(stub.content).toContain("&desktop_enabled=0&");
});

test("a history.dat without the setting reads as enabled", () => {
  loadHistoryPlugin({});
  theWebUI.addAndShowSettings();
  expect($("#not_enabled").prop("checked")).toBe(true);
  expect(theWebUI.historyWasChanged()).toBe(false);
});

test("switched off: no desktop notification, the History tab still gets the row", () => {
  const plugin = loadHistoryPlugin({ desktop_enabled: 0 });
  plugin.onGetHistory({ mode: false, items: [item] });
  expect(table.addRowById).toHaveBeenCalledTimes(1);
  expect(constructed).toHaveLength(0);
  jest.advanceTimersByTime(30000);
  expect(theWebUI.requestWithoutTimeout).not.toHaveBeenCalled();

  // While the History tab is open it keeps polling.
  theWebUI.activeView = "history";
  plugin.onGetHistory({ mode: false, items: [{ ...item, action_time: 1001, hash: "h2" }] });
  expect(table.addRowById).toHaveBeenCalledTimes(2);
  expect(constructed).toHaveLength(0);
  jest.advanceTimersByTime(3000);
  expect(theWebUI.requestWithoutTimeout).toHaveBeenCalledTimes(1);
});

test("switched on: the notification fires and background polling continues", () => {
  const plugin = loadHistoryPlugin({ desktop_enabled: 1 });
  plugin.onGetHistory({ mode: false, items: [item] });
  expect(constructed).toEqual([{ title: theUILang.Finished, body: "Some Release" }]);
  jest.advanceTimersByTime(3000);
  expect(theWebUI.requestWithoutTimeout).toHaveBeenCalledWith("?action=gethistory", expect.anything());
});

test("without permission nothing fires and nothing polls in the background", () => {
  const plugin = loadHistoryPlugin({ desktop_enabled: 1 });
  FakeNotification.permission = "default";
  plugin.onGetHistory({ mode: false, items: [item] });
  expect(constructed).toHaveLength(0);
  jest.advanceTimersByTime(30000);
  expect(theWebUI.requestWithoutTimeout).not.toHaveBeenCalled();
});

test("switching back on resumes polling without a reload, and only once", () => {
  const plugin = loadHistoryPlugin({ desktop_enabled: 0 });
  plugin.onGetHistory({ mode: false, items: [] });
  expect(jest.getTimerCount()).toBe(0);

  theWebUI.addAndShowSettings();
  // Saving something else while it stays off starts nothing.
  $("#history_limit").val("200");
  theWebUI.setSettings();
  expect(theWebUI.request).toHaveBeenCalledTimes(1);
  const [qs, [callback, ctx]] = theWebUI.request.mock.calls[0];
  expect(qs).toBe("?action=sethistory");
  theWebUI.history.limit = 200;
  callback.call(ctx);
  expect(theWebUI.requestWithoutTimeout).not.toHaveBeenCalled();

  $("#not_enabled").prop("checked", true).trigger("change");
  theWebUI.setSettings();
  expect(theWebUI.request).toHaveBeenCalledTimes(2);

  // The server's reply is a script that replaces theWebUI.history, and it
  // runs before the callback.
  theWebUI.history.desktop_enabled = 1;
  callback.call(ctx);
  expect(theWebUI.requestWithoutTimeout).toHaveBeenCalledTimes(1);
  expect(theWebUI.requestWithoutTimeout.mock.calls[0][0]).toBe("?action=gethistory");

  // The poll it started answers and reschedules; saving again must not
  // start a second loop next to it.
  plugin.onGetHistory({ mode: false, items: [] });
  expect(jest.getTimerCount()).toBe(1);
  callback.call(ctx);
  expect(theWebUI.requestWithoutTimeout).toHaveBeenCalledTimes(1);
});

test("switching back on does not replay what happened while it was off", () => {
  const plugin = loadHistoryPlugin({ desktop_enabled: 0 });
  plugin.onGetHistory({ mode: true, items: [] });

  theWebUI.addAndShowSettings();
  $("#not_enabled").prop("checked", true).trigger("change");
  theWebUI.setSettings();
  const [, [callback, ctx]] = theWebUI.request.mock.calls[0];
  theWebUI.history.desktop_enabled = 1;
  callback.call(ctx);

  // The first answer carries the events from while it was off.
  plugin.onGetHistory({ mode: false, items: [item, { ...item, action_time: 1001, hash: "h2" }] });
  expect(table.addRowById).toHaveBeenCalledTimes(2);
  expect(constructed).toHaveLength(0);

  // From then on each new event is shown.
  plugin.onGetHistory({ mode: false, items: [{ ...item, action_time: 1002, hash: "h3" }] });
  expect(constructed).toHaveLength(1);
});
