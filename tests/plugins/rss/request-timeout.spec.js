import { readFileSync, readdirSync } from "fs";
import { CategoryList } from "../../../js/category-list";
import * as bbcodeModule from "../../../plugins/rss/bbcode";

// The feed list is reloaded by plugins/rss/init.js with the WebUI's request
// timeout. A reload that times out names RSS in its message, not rTorrent,
// and schedules one more reload; however many requests time out, only one
// reload is ever pending, and a list that arrives cancels it.

window.$ = require("jquery");
window.theWebUI = {
  version: "0.0.0",
  settings: {
    "webui.needmessage": true,
    "webui.reqtimeout": 10000,
    "webui.ignore_timeouts": 0,
  },
  showFlags: 0xffff,
  systemInfo: { rTorrent: { apiVersion: 10, iVersion: 0x908, started: true } },
  categoryList: new CategoryList({}),
  resizeTop: () => {},
};
window.GetActiveLanguage = () => "en";
window.rsstestingbbcodeModule = bbcodeModule;

document.body.append(
  ...["category-list", "panel-label"].map((elementTag) =>
    Object.assign(document.createElement("template"), {
      id: `${elementTag}-template`,
      innerHTML: '<link rel="stylesheet" />',
    })
  )
);

function run(code) {
  const scriptEl = document.createElement("script");
  scriptEl.setAttribute("type", "text/javascript");
  scriptEl.textContent = code;
  document.head.appendChild(scriptEl);
}

for (const src of [
  "../js/sanitize.js",
  "../js/sanitize.config.js",
  "../js/custom-elements.js",
  "../js/category-list-elements.js",
  "../lang/en.js",
  "../js/common.js",
  "../js/content.js",
  "../js/rtorrent.js",
  "../js/plugins.js",
]) {
  run(readFileSync(src, { encoding: "utf-8" }));
}
run(
  "(function () { var plugin = new rPlugin('rss', 4.0, 'a', 'b', 'c', 'd'); plugin.path='../plugins/rss/'; " +
    readFileSync("../plugins/rss/init.js", { encoding: "utf-8" }).replace(
      "var bbcode = null;",
      "var bbcode = window.rsstestingbbcodeModule;"
    ) +
    "; })();"
);

// The plugin's English strings, without letting the file announce that the
// language has loaded (which would build the plugin's interface).
function loadRSSLang(file) {
  const get = thePlugins.get;
  thePlugins.get = () => ({ langLoaded() {} });
  try {
    run(readFileSync(file, { encoding: "utf-8" }));
  } finally {
    thePlugins.get = get;
  }
}
loadRSSLang("../plugins/rss/lang/en.js");

const emptyList = { errors: [], list: [], groups: [] };
let requests;

beforeEach(() => {
  jest.useFakeTimers();
  requests = [];
  theWebUI.settings["webui.ignore_timeouts"] = 0;
  theWebUI.requestWithTimeout = (qs, onComplete, onTimeout) =>
    requests.push({ qs, complete: (d) => onComplete[0].call(onComplete[1], d), timeout: onTimeout });
  theWebUI.show = jest.fn();
  theWebUI.timeout = jest.fn();
  theWebUI.showErrors = jest.fn();
  theWebUI.getTable = () => ({ setRowById() {}, removeRow() {} });
  theWebUI.torrents = {};
  theWebUI.rssItems = {};
  jest.spyOn(theWebUI.categoryList, "refresh").mockImplementation(() => {});
  jest.spyOn(theWebUI.categoryList, "syncWithPrunedSelection").mockImplementation(() => {});
  window.noty = jest.fn();
});

afterEach(() => {
  theWebUI.clearRSSRetry && theWebUI.clearRSSRetry();
  jest.clearAllTimers();
  jest.useRealTimers();
  jest.restoreAllMocks();
});

const loads = () => requests.filter((r) => r.qs === "?action=loadrss");

test("a feed list request that times out says so in RSS's own words", () => {
  theWebUI.loadRSS();
  loads()[0].timeout();

  expect(theUILang.rssRequestTimedOut).toEqual(expect.any(String));
  expect(theUILang.rssRequestTimedOut).not.toEqual(theUILang.Request_timed_out);
  expect(noty).toHaveBeenCalledWith(theUILang.rssRequestTimedOut, "alert");
  expect(noty).not.toHaveBeenCalledWith(theUILang.Request_timed_out, expect.anything());
  expect(theWebUI.timeout).not.toHaveBeenCalled();
});

test("the message follows webui.ignore_timeouts", () => {
  theWebUI.settings["webui.ignore_timeouts"] = 1;
  theWebUI.loadRSS();
  loads()[0].timeout();

  expect(noty).not.toHaveBeenCalled();
  jest.advanceTimersByTime(10000);
  expect(loads()).toHaveLength(2);
});

test("a timed out request reloads the list once the request timeout has passed", () => {
  theWebUI.loadRSS();
  loads()[0].timeout();

  jest.advanceTimersByTime(9999);
  expect(loads()).toHaveLength(1);
  jest.advanceTimersByTime(1);
  expect(loads()).toHaveLength(2);
});

test("requests that time out together leave one reload pending, not one each", () => {
  theWebUI.loadRSS();
  theWebUI.loadRSS();
  theWebUI.RSSRefresh();
  for (const r of requests)
    r.timeout();

  jest.advanceTimersByTime(10000);
  expect(loads()).toHaveLength(3);
  jest.advanceTimersByTime(60000);
  expect(loads()).toHaveLength(3);
});

test("a chain that keeps timing out stays a single chain", () => {
  theWebUI.loadRSS();
  loads()[0].timeout();
  for (let round = 1; round <= 4; round++) {
    // The periodic reload starts while the previous retry is still in flight.
    jest.advanceTimersByTime(10000);
    theWebUI.loadRSS();
    for (const r of loads().slice(-2))
      r.timeout();
  }
  const before = loads().length;
  jest.advanceTimersByTime(10000);
  expect(loads().length - before).toBe(1);
});

test("a load started while a reload is pending replaces it", () => {
  theWebUI.loadRSS();
  loads()[0].timeout();
  theWebUI.loadRSS();

  jest.advanceTimersByTime(60000);
  expect(loads()).toHaveLength(2);
});

test("a list that arrives cancels the pending reload", () => {
  theWebUI.loadRSS();
  theWebUI.RSSRefresh();
  loads()[0].timeout();
  requests.find((r) => r.qs === "?action=rssrefresh").complete(emptyList);

  jest.advanceTimersByTime(60000);
  expect(loads()).toHaveLength(1);
});

test("every language of the plugin has the message", () => {
  const dir = "../plugins/rss/lang/";
  const files = readdirSync(dir).filter((f) => f.endsWith(".js"));
  expect(files.length).toBeGreaterThan(1);
  for (const file of files) {
    delete theUILang.rssRequestTimedOut;
    loadRSSLang(dir + file);
    expect([file, typeof theUILang.rssRequestTimedOut]).toEqual([file, "string"]);
    expect([file, theUILang.rssRequestTimedOut.length > 0]).toEqual([file, true]);
  }
  loadRSSLang(dir + "en.js");
});
