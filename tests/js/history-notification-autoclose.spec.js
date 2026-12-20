import { readFileSync } from "fs";

// The real plugins/history/init.js, driven through the real desktop-notify.js
// and the real linked() from js/common.js. Only the browser's Notification
// constructor and the server round trips are stand-ins.

function loadScript(source) {
  const script = document.createElement("script");
  script.textContent = source;
  document.body.appendChild(script);
}

const shown = [];
class FakeNotification {
  constructor(title, options) {
    this.title = title;
    this.body = options && options.body;
    this.closed = false;
    shown.push(this);
  }
  addEventListener() {}
  close() {
    this.closed = true;
  }
}
FakeNotification.permission = "granted";
FakeNotification.requestPermission = (cb) => cb(FakeNotification.permission);

beforeAll(() => {
  window.$ = require("jquery");
  window.Notification = FakeNotification;
  loadScript(readFileSync("../lang/en.js", "utf8"));
  loadScript(readFileSync("../js/common.js", "utf8"));
  loadScript(readFileSync("../plugins/history/desktop-notify.js", "utf8"));
});

function loadHistoryPlugin(history) {
  document.body.querySelectorAll("#st_history").forEach((el) => el.remove());
  shown.length = 0;
  window.injectScript = (path, cb) => cb();
  window.rTorrentStub = function () {};
  window.dxSTable = function () {};
  window.theTabs = { onShow: jest.fn() };
  window.theRequestManager = { addRequest: jest.fn(), map: (s) => s };
  Object.assign(window.theUILang, {
    notifTip: { default: "default", granted: "granted", denied: "denied", false: "unsupported" },
  });
  const table = { clearRows: jest.fn(), addRowById: jest.fn(), refreshRows: jest.fn(), sortId: null };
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

test("auto-close on: the notification closes after the interval", () => {
  const plugin = loadHistoryPlugin({ autoclose: 1, closeinterval: 5 });
  plugin.onGetHistory({ mode: false, items: [item] });
  expect(shown).toHaveLength(1);
  jest.advanceTimersByTime(4999);
  expect(shown[0].closed).toBe(false);
  jest.advanceTimersByTime(1);
  expect(shown[0].closed).toBe(true);
});

test("auto-close off: the notification stays until the user dismisses it", () => {
  const plugin = loadHistoryPlugin({ autoclose: 0, closeinterval: 5 });
  plugin.onGetHistory({ mode: false, items: [item] });
  expect(shown).toHaveLength(1);
  jest.advanceTimersByTime(600000);
  expect(shown[0].closed).toBe(false);
});

test("the setting is read when the notification is shown, not at load", () => {
  const plugin = loadHistoryPlugin({ autoclose: 1, closeinterval: 5 });
  // Saving the settings page replaces theWebUI.history with the server's copy.
  theWebUI.history = { ...theWebUI.history, autoclose: 0 };
  plugin.onGetHistory({ mode: false, items: [item] });
  jest.advanceTimersByTime(600000);
  expect(shown[0].closed).toBe(false);

  theWebUI.history = { ...theWebUI.history, autoclose: 1, closeinterval: 2 };
  plugin.onGetHistory({ mode: false, items: [{ ...item, action_time: 1001, hash: "h2" }] });
  jest.advanceTimersByTime(2000);
  expect(shown[1].closed).toBe(true);
});

test("the settings page reflects and sends the stored choice", () => {
  loadHistoryPlugin({ autoclose: 0, closeinterval: 7 });
  theWebUI.addAndShowSettings();
  expect($("#not_autoclose").prop("checked")).toBe(false);
  expect($("#not_closeinterval").prop("disabled")).toBe(true);
  expect(theWebUI.historyWasChanged()).toBe(false);

  $("#not_autoclose").prop("checked", true).trigger("change");
  expect($("#not_closeinterval").prop("disabled")).toBe(false);
  expect(theWebUI.historyWasChanged()).toBe(true);
  const stub = new rTorrentStub();
  stub.sethistory();
  expect(stub.content).toContain("&closeinterval=7&autoclose=1&");
});
