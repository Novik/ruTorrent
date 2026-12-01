import { readFileSync } from "fs";

function loadScript(source) {
  const script = document.createElement("script");
  script.textContent = source;
  document.body.appendChild(script);
}

test("the retrackers settings page reads, compares and sends the suppression setting", () => {
  window.$ = require("jquery");
  window.$$ = (id) => document.getElementById(id);
  window.theUILang = { retrackersSuppressRestart: "restart window" };
  window.rTorrentStub = function () {};
  window.theWebUI = {
    addAndShowSettings: jest.fn(),
    setSettings: jest.fn(),
    request: jest.fn(),
    retrackers: { list: [], todelete: ["gone"], suppress: 1, tosuppress: ["one", "t w"], dontAddPrivate: 1, addToBegin: 0 },
  };
  window.testPlugin = {
    enabled: true,
    canChangeOptions: () => true,
    loadMainCSS: jest.fn(),
    loadLang: jest.fn(),
    attachPageToOptions: (page) => document.body.appendChild(page),
  };
  loadScript(`(function () {
    var plugin = window.testPlugin;
    ${readFileSync("../plugins/retrackers/init.js", "utf8")}
    plugin.onLangLoaded();
  })();`);

  // The switch states when the setting does not reach new torrents.
  expect($("#suppress_trackers").parent().next().children("small").text()).toBe("restart window");
  theWebUI.addAndShowSettings();
  expect($("#suppress_trackers").prop("checked")).toBe(true);
  expect($("#sretrackers").val()).toBe("one\nt w");
  expect($("#dretrackers").val()).toBe("gone");
  expect(theWebUI.retrackersWasChanged()).toBe(false);

  $("#sretrackers").val("one\n t w \n\n");
  expect(theWebUI.retrackersWasChanged()).toBe(false);
  $("#sretrackers").val("one");
  expect(theWebUI.retrackersWasChanged()).toBe(true);
  $("#sretrackers").val("one\nt x");
  expect(theWebUI.retrackersWasChanged()).toBe(true);
  $("#sretrackers").val("one\nt w");
  $("#suppress_trackers").prop("checked", false);
  expect(theWebUI.retrackersWasChanged()).toBe(true);
  theWebUI.setSettings();
  expect(theWebUI.request).toHaveBeenCalledWith("?action=setretrackers");

  $("#suppress_trackers").prop("checked", true);
  $("#sretrackers").val("one\n\nt w,=&");
  const stub = new rTorrentStub();
  stub.setretrackers();
  expect(stub.content).toBe("dont_private=1&add_begin=0&suppress=1&tracker=&todelete=gone&tosuppress=one&tosuppress=t%20w%2C%3D%26");

  theWebUI.retrackers = { list: [], todelete: [], suppress: null, dontAddPrivate: 1, addToBegin: 0 };
  theWebUI.addAndShowSettings();
  expect($("#suppress_trackers").prop("checked")).toBe(false);
  expect($("#sretrackers").val()).toBe("");
  expect(theWebUI.retrackersWasChanged()).toBe(false);
});
