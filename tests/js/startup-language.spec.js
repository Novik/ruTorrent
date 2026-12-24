import { readFileSync } from "fs";

window.$ = window.jQuery = require("jquery");

/*
 * jQuery's ready and the module script of index.html both start the interface,
 * in either order. The module script is run here as index.html has it.
 */
const moduleScript = readFileSync("../index.html", { encoding: "utf-8" })
  .match(/<script type="module">([\s\S]*?)<\/script>/)[1]
  .replace(/import \* as (\w+) from "[^"]+";/g, "const $1 = { BackgroundTask: class {} };");

function run(code) {
  const scriptEl = document.createElement("script");
  scriptEl.textContent = code;
  document.body.appendChild(scriptEl);
}

function load(language) {
  const pending = [];
  delete window.__uiLangReady;
  delete window.__rutorrentModules;
  window.GetActiveLanguage = () => language;
  window.loadUILang = jest.fn((done) => pending.push(done));
  run(
    readFileSync("../js/webui.js", { encoding: "utf-8" })
      .replace("var theWebUI =", "window.theWebUI =")
      .replace(/\bimport\(/g, "window.importModule(")
      .replace(/\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/, "")
  );
  window.importModule = () => new Promise(() => {});
  window.makeContent = jest.fn();
  window.theContextMenu = { init() {} };
  window.theTabs = { init() {}, tabs: {} };
  window.theStatusTip = { init() {} };
  window.createCategoryList = () => ({});
  theWebUI.refreshUILangLabels = jest.fn();
  theWebUI.init = jest.fn();
  return () => pending.forEach((done) => done());
}

describe("startup in another language than English", () => {
  beforeAll(() => {
    run(readFileSync("../lang/en.js", { encoding: "utf-8" }));
    run(readFileSync("../js/common.js", { encoding: "utf-8" }));
    for (const name of ["TYPE_STRING", "TYPE_NUMBER", "TYPE_PROGRESS", "TYPE_PEERS", "TYPE_SEEDS", "ALIGN_RIGHT"])
      window[name] = name;
    window.theFormatter = {};
    window.rSpeedGraph = function () {};
    window.dxSTable = function () {};
    window.Timer = function () {};
  });

  it.each([
    ["jQuery's ready first", () => { theWebUI.bootUI(); run(`{${moduleScript}}`); }],
    ["the module script first", () => { run(`{${moduleScript}}`); theWebUI.bootUI(); }],
  ])("waits for the language file, %s", async (_name, start) => {
    const languageLoaded = load("fr");
    start();
    await Promise.resolve();
    expect(window.loadUILang).toHaveBeenCalledTimes(1);
    expect(window.makeContent).not.toHaveBeenCalled();

    languageLoaded();
    await Promise.resolve();
    expect(theWebUI.refreshUILangLabels).toHaveBeenCalledTimes(1);
    expect(window.makeContent).toHaveBeenCalledTimes(1);
  });

  it("does not wait in English", () => {
    load("en");
    run(`window.__rutorrentModules = [{ BackgroundTask: class {} }, {}];`);
    theWebUI.bootUI();
    expect(window.makeContent).toHaveBeenCalledTimes(1);
  });
});
