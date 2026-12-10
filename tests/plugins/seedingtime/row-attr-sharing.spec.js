import { readFileSync } from "fs";

window.$ = window.jQuery = require("jquery");
window.theWebUI = {
  resource: {},
  settings: {},
  deltaTime: 0,
  config() {},
  setSettings() {},
  getTable: () => ({ renameColumnById() {}, removeColumnById() {} }),
  tables: { trt: { columns: [], format: (_t, a) => a } },
};
for (const src of ["../lang/en.js", "../js/common.js", "../js/stable.js"]) {
  const s = document.createElement("script");
  s.textContent = readFileSync(src, "utf-8");
  document.body.appendChild(s);
}
window.thePlugins = { isInstalled: () => false };
window.theRequestManager = { map: (c) => c, addRequest: () => 1, removeRequest() {} };
{
  const code = readFileSync("../plugins/seedingtime/init.js", "utf-8");
  const s = document.createElement("script");
  s.textContent =
    "(function(){var plugin={enabled:true,loadLang(){},loadMainCSS(){},canChangeColumns(){return true},canChangeOptions(){return false},allStuffLoaded:true};" +
    code +
    "\nwindow.__seedingtimePlugin=plugin;})();";
  document.body.appendChild(s);
}
const plugin = window.__seedingtimePlugin;

function makeTable() {
  const t = Object.create(window.dxSTable.prototype);
  t.prefix = "trt";
  t.ids = ["name"];
  Object.defineProperty(t, "cols", { value: 1 });
  t.rowdata = {};
  t.rowSel = {};
  t.rowIDs = [];
  t.viewRows = 0;
  t.format = (_t, a) => a;
  t.markRowDirty = () => {};
  t.markViewRowsChange = () => {};
  t.setValuesByIds = () => false;
  t.setIcon = () => false;
  return t;
}

describe("seedingtime row attribute isolation on real dxSTable", () => {
  it("does not leak one row's highlight change into other or newly added rows", () => {
    theWebUI.settings[plugin.highlightSetting] = "1d";
    const t = makeTable();

    t.setRowById({ name: "a", seedingtime: 10 }, "A", "i", {});
    t.setRowById({ name: "b", seedingtime: 10 }, "B", "i", {});
    expect(t.getAttr("A", plugin.highlightAttr)).toBe("0");
    expect(t.getAttr("B", plugin.highlightAttr)).toBe("0");

    // Row A crosses the limit on a later poll
    t.setRowById({ name: "a", seedingtime: 2 * 86400 }, "A", "i", {});
    expect(t.getAttr("A", plugin.highlightAttr)).toBe("1");
    expect(t.getAttr("B", plugin.highlightAttr)).toBe("0");

    // A newly added young torrent must not inherit row A's highlight
    t.setRowById({ name: "c", seedingtime: 10 }, "C", "i", {});
    expect(t.getAttr("C", plugin.highlightAttr)).toBe("0");
  });
});
