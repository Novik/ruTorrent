import { readFileSync } from "fs";
window.$ = window.jQuery = require("jquery");

// A list response is keyed by torrent id. Core accepts rTorrent's own ids
// (info-hashes) and nothing else, unless a gateway that keys torrents
// differently declares its ids through rTorrentStub.prototype.isTorrentId.
const HASH = "0123456789abcdef0123456789abcdef01234567";
const UPPER = HASH.toUpperCase();
const SUFFIXED = HASH + "alice";
const gatewayIds = id => /^[a-f0-9]{40}([a-z0-9_]{1,32})?$/i.test(id);

function load(path, prefix = "", suffix = "") {
  const script = document.createElement("script");
  script.textContent = prefix + readFileSync(path, "utf8") + suffix;
  document.body.appendChild(script);
}
function setup() {
  document.body.innerHTML = "";
  window.theWebUI = { settings: {"webui.needmessage": true}, showFlags: 0xffff,
    systemInfo: {rTorrent: {apiVersion: 10, iVersion: 0x908, started: true}} };
  for (const path of ["../lang/en.js", "../js/common.js", "../js/content.js", "../js/rtorrent.js"]) load(path);
  correctContent();
  window.__httprpc = { enabled: true };
  load("../plugins/httprpc/init.js", "(function(){var plugin=window.__httprpc;", "})();");
  window.noty = jest.fn();
  theRequestManager.cid = 7;
  theRequestManager.torrents = {};
}
function row(name = "kept") {
  const values = Array(35).fill("0");
  values[4] = name; values[5] = "1"; values[7] = "1"; values[14] = "";
  values[25] = "/kept"; values[29] = ""; values[30] = "";
  return values;
}
$.ajaxTransport("+json +xml", options => {
  if (!window.__idwire) return;
  return {
    send(_headers, complete) {
      complete(200, "OK", {text: window.__idwire}, "Content-Type: application/json\r\n");
    },
    abort() {},
  };
});
function list(body) {
  const ok = jest.fn(); const error = jest.fn();
  window.__idwire = JSON.stringify(body);
  try { Ajax("?list=1", true, ok, jest.fn(), error); }
  finally { delete window.__idwire; }
  return {ok, error};
}
function expectRefused(x, kept) {
  expect(x.ok).not.toHaveBeenCalled();
  expect(x.error).toHaveBeenCalledTimes(1);
  expect(theRequestManager.cid).toBe(7);
  expect(theRequestManager.torrents).toEqual(kept);
}

beforeEach(setup);

describe("default ids", () => {
  test("the hook exists and accepts exactly 40 hex characters", () => {
    expect(typeof rTorrentStub.prototype.isTorrentId).toBe("function");
    expect(rTorrentStub.prototype.isTorrentId(HASH)).toBe(true);
    expect(rTorrentStub.prototype.isTorrentId(UPPER)).toBe(true);
    for (const id of [SUFFIXED, HASH.slice(1), "", "g".repeat(40), HASH + "\n"])
      expect(rTorrentStub.prototype.isTorrentId(id)).toBe(false);
  });
  test.each([HASH, UPPER])("an info-hash key %s is accepted as before", id => {
    const x = list({t: {[id]: row()}, cid: 8, full: 1});
    expect(x.error).not.toHaveBeenCalled();
    expect(Object.keys(x.ok.mock.calls[0][0].torrents)).toEqual([id]);
    expect(theRequestManager.cid).toBe(8);
  });
  test("an info-hash in d is accepted as before", () => {
    theRequestManager.torrents[HASH] = row();
    const x = list({t: {}, cid: 8, d: [HASH]});
    expect(x.error).not.toHaveBeenCalled();
    expect(theRequestManager.torrents).toEqual({});
  });
  test("a suffixed key is refused whole", () => {
    const kept = {[HASH]: row()};
    theRequestManager.torrents[HASH] = kept[HASH];
    expectRefused(list({t: {[HASH]: {12: "1"}, [SUFFIXED]: row()}, cid: 8}), kept);
  });
  test("a suffixed id in d is refused", () => {
    const kept = {[HASH]: row()};
    theRequestManager.torrents[HASH] = kept[HASH];
    expectRefused(list({t: {}, cid: 8, d: [SUFFIXED]}), kept);
  });
});

describe("ids a gateway declares", () => {
  beforeEach(() => { rTorrentStub.prototype.isTorrentId = gatewayIds; });

  test("a declared key is accepted next to an info-hash", () => {
    const x = list({t: {[HASH]: row("own"), [SUFFIXED]: row("foreign")}, cid: 8, full: 1});
    expect(x.error).not.toHaveBeenCalled();
    const torrents = x.ok.mock.calls[0][0].torrents;
    expect(Object.keys(torrents).sort()).toEqual([HASH, SUFFIXED]);
    expect(torrents[SUFFIXED].name).toBe("foreign");
    expect(theRequestManager.torrents[SUFFIXED]).toBeDefined();
  });
  test("a declared id in d removes that torrent", () => {
    theRequestManager.torrents[SUFFIXED] = row();
    theRequestManager.torrents[HASH] = row();
    const x = list({t: {}, cid: 8, d: [SUFFIXED]});
    expect(x.error).not.toHaveBeenCalled();
    expect(Object.keys(theRequestManager.torrents)).toEqual([HASH]);
  });
  test.each([
    ["markup", HASH + "<b>"],
    ["short hash", HASH.slice(1) + "_bob"],
    ["empty", ""],
    ["suffix too long", HASH + "a".repeat(33)],
    ["newline", HASH + "alice\n"],
  ])("a malformed key (%s) is still refused", (_name, id) => {
    const kept = {[HASH]: row()};
    theRequestManager.torrents[HASH] = kept[HASH];
    expectRefused(list({t: {[id]: row()}, cid: 8}), kept);
  });
  test("a non-string id in d is refused before the hook sees it", () => {
    const seen = [];
    rTorrentStub.prototype.isTorrentId = id => { seen.push(id); return true; };
    const kept = {[HASH]: row()};
    theRequestManager.torrents[HASH] = kept[HASH];
    expectRefused(list({t: {}, cid: 8, d: [42]}), kept);
    expect(seen).toEqual([]);
  });
  test("row checks still apply to a declared key", () => {
    const kept = {[HASH]: row()};
    theRequestManager.torrents[HASH] = kept[HASH];
    expectRefused(list({t: {[SUFFIXED]: ["0"]}, cid: 8}), kept);
  });
});
