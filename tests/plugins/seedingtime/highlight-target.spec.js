import { readFileSync } from "fs";

// The highlight on the real dxSTable: rows drawn, recycled while scrolling,
// columns moved, hidden and removed, with the plugin's own stylesheet applied
// so that what is asserted is what the browser would paint.
window.$ = window.jQuery = require("jquery");
window.theWebUI = {
  settings: {},
  deltaTime: 0,
  sizeDecimalPlaces: () => 2,
  config() {},
  setSettings() {},
  tables: { trt: { columns: [], format: (_t, a) => a } },
};
for (const src of [
  "../lang/en.js",
  "../js/browser.js",
  "../js/common.js",
  "../js/objects.js",
  "../js/stable.js",
]) {
  const el = document.createElement("script");
  el.textContent = readFileSync(src, "utf-8");
  document.head.appendChild(el);
}
window.thePlugins = { isInstalled: () => false, get: () => ({ langLoaded() {} }) };
window.theRequestManager = { map: (c) => c, addRequest: () => 1, removeRequest() {} };
{
  const el = document.createElement("script");
  el.textContent = readFileSync("../plugins/seedingtime/lang/en.js", "utf-8");
  document.head.appendChild(el);
}
const pluginCss = document.createElement("style");
pluginCss.textContent = readFileSync("../plugins/seedingtime/seedingtime.css", "utf-8");
document.head.appendChild(pluginCss);
const plugin = (() => {
  const el = document.createElement("script");
  el.textContent =
    "(function(){var plugin={enabled:true,loadLang(){},loadMainCSS(){},canChangeColumns(){return true},canChangeOptions(){return true},allStuffLoaded:true};" +
    readFileSync("../plugins/seedingtime/init.js", "utf-8") +
    "\nwindow.__seedingtimePlugin=plugin;})();";
  document.head.appendChild(el);
  return window.__seedingtimePlugin;
})();

// What init.js left in the settings model, before any test touches it.
const seededTarget = theWebUI.settings["webui.seedingtime.highlight_target"];

const DAY = 86400;
const columns = () => [
  { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
  { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
  { text: "Finished", width: "100px", id: "seedingtime", type: window.TYPE_NUMBER },
  { text: "Added", width: "110px", id: "addtime", type: window.TYPE_NUMBER },
];

let table;
function makeTable() {
  for (const el of document.querySelectorAll("#List")) el.remove();
  const cont = document.createElement("div");
  cont.id = "List";
  document.body.appendChild(cont);
  table = new window.dxSTable();
  table.prefix = "trt";
  table.format = (_, arr) => arr;
  table.create(cont, columns(), "trt");
  table.syncDOMAsync = () => {};
  table._cachedBodyH = 400;
  return table;
}
theWebUI.getTable = (prefix) => (prefix === "trt" ? table : null);

// Torrent i has finished for i days.
function addTorrents(n) {
  theWebUI.torrents = {};
  for (let i = 0; i < n; i++) {
    const t = { name: `t${String(i).padStart(4, "0")}`, size: i, seedingtime: i * DAY, addtime: 1700000000 + i };
    theWebUI.torrents[`H${i}`] = t;
    table.setRowById(t, `H${i}`, "Status_Up", {});
  }
  table.refreshRows();
}

const shaded = (td) => getComputedStyle(td).boxShadow !== "";
const cellOf = (tr, id) => tr.querySelector(`td[data-col="${id}"]`);
const shadedCols = (tr) =>
  Array.from(tr.cells).filter(shaded).map((td) => td.getAttribute("data-col"));

function setTarget(value) {
  theWebUI.settings[plugin.targetSetting] = value;
  theWebUI.setSettings(); // wrapped by the plugin, as when Settings > OK is clicked
}

beforeAll(() => {
  theDialogManager.items.stg = { beforeShow: null, afterShow: null, beforeHide: null, afterHide: null };
  $("<div>").attr({ id: "st_gl" }).append($("<fieldset>").append($("<div>").addClass("row"))).appendTo(document.body);
  plugin.onLangLoaded();
});

beforeEach(() => {
  theWebUI.settings[plugin.highlightSetting] = "5d";
  theWebUI.settings[plugin.targetSetting] = "";
  makeTable();
  plugin.applyTarget();
});

describe("seedingtime highlight target", () => {
  it("shades the whole row by default, as before", () => {
    addTorrents(10);
    expect(shadedCols($$("H7"))).toEqual(["name", "size", "seedingtime", "addtime"]);
    expect(shadedCols($$("H2"))).toEqual([]);
    expect(table.dCont[0].hasAttribute(plugin.targetAttr)).toBe(false);
  });

  it("shades only the chosen column's cell, not the row", () => {
    setTarget("addtime");
    addTorrents(10);
    expect(shadedCols($$("H7"))).toEqual(["addtime"]);
    expect(shadedCols($$("H2"))).toEqual([]);
    expect($$("H7").getAttribute(plugin.highlightAttr)).toBe("1");
  });

  it("applies a saved column as soon as the rows reach the list", () => {
    // as loaded at startup: in the settings, with no Settings > OK
    theWebUI.settings[plugin.targetSetting] = "addtime";
    addTorrents(10);
    expect(shadedCols($$("H7"))).toEqual(["addtime"]);
  });

  it("keeps the selection colour on a selected row", () => {
    setTarget("addtime");
    addTorrents(10);
    table.rowSel.H7 = true;
    table.refreshSelection();
    expect(shadedCols($$("H7"))).toEqual([]);
  });

  it("follows the column when it is moved", () => {
    setTarget("seedingtime");
    addTorrents(10);
    table.moveColumn(2, 0); // Finished becomes the first column
    expect($$("H7").cells[0].getAttribute("data-col")).toBe("seedingtime");
    expect(shadedCols($$("H7"))).toEqual(["seedingtime"]);
    // rows drawn after the move
    table.setRowById({ name: "new", size: 1, seedingtime: 9 * DAY, addtime: 1 }, "NEW", "Status_Up", {});
    table.sortId = "size";
    table.Sort();
    expect(shadedCols($$("NEW"))).toEqual(["seedingtime"]);
  });

  it("does not move the mark to another cell when columns are hidden", () => {
    setTarget("addtime");
    addTorrents(10);
    table.toggleColumn(1); // Size hidden
    expect(shadedCols($$("H7"))).toEqual(["addtime"]);
    table.toggleColumn(table.getColOrder(table.getColById("addtime"))); // Added hidden
    expect(cellOf($$("H7"), "addtime").style.display).toBe("none");
    expect(shadedCols($$("H7")).filter((c) => c !== "addtime")).toEqual([]);
  });

  it("keeps marking the right column after an earlier column is removed", () => {
    setTarget("addtime");
    addTorrents(10);
    table.removeColumnById("size");
    expect(shadedCols($$("H7"))).toEqual(["addtime"]);
    table.setRowById({ name: "new", seedingtime: 9 * DAY, addtime: 1 }, "NEW", "Status_Up", {});
    table.sortId = "name";
    table.Sort();
    expect(shadedCols($$("NEW"))).toEqual(["addtime"]);
  });

  it("leaves no stale mark on rows recycled while scrolling", () => {
    setTarget("addtime");
    addTorrents(2000);
    table.moveColumn(3, 1);
    let recycled = 0;
    const update = table._updateRecycledRow;
    table._updateRecycledRow = function (...args) {
      recycled++;
      return update.apply(this, args);
    };
    let checked = 0;
    // jsdom has no scrolling, so the position is handed over as syncDOM
    // does it for a scrollTo().
    for (let top = 0; top <= 2000 * 19; top += 19 * 25) {
      table.scrollTop = top;
      table.refreshRows();
      for (const tr of table.tBody[0].rows) {
        const old = theWebUI.torrents[tr.id].seedingtime >= 5 * DAY;
        expect(tr.getAttribute(plugin.highlightAttr)).toBe(old ? "1" : "0");
        expect(shadedCols(tr)).toEqual(old ? ["addtime"] : []);
        Array.from(tr.cells).forEach((td, i) =>
          expect(td.getAttribute("data-col")).toBe(table.ids[table.colOrder[i]]));
        checked++;
      }
    }
    expect(checked).toBeGreaterThan(2000);
    expect(recycled).toBeGreaterThan(1000);
  });

  it("re-applies when the setting changes, with no row redrawn", () => {
    addTorrents(10);
    const tr = $$("H7");
    setTarget("addtime");
    expect(shadedCols(tr)).toEqual(["addtime"]);
    setTarget("name");
    expect(shadedCols(tr)).toEqual(["name"]);
    setTarget("");
    expect(shadedCols(tr)).toEqual(["name", "size", "seedingtime", "addtime"]);
    expect($$("H7")).toBe(tr);
  });

  it("quotes a column id that is not a CSS identifier", () => {
    const css = plugin.targetCSS('a"b\\c');
    expect(css).toContain('td[data-col="a\\"b\\\\c"]');
    expect(css).toContain('.stable[data-seedingtime-target="a\\"b\\\\c"]');
  });

  it("gives each row its own attribute object on the real table", () => {
    setTarget("addtime");
    addTorrents(3);
    expect(table.rowdata.H1.attr).not.toBe(table.rowdata.H2.attr);
    const t = theWebUI.torrents.H1;
    t.seedingtime = 9 * DAY;
    table.setRowById(t, "H1", "Status_Up", {});
    table.syncDOM();
    expect(table.getAttr("H1", plugin.highlightAttr)).toBe("1");
    expect(table.getAttr("H2", plugin.highlightAttr)).toBe("0");
    expect(shadedCols($$("H1"))).toEqual(["addtime"]);
    expect(shadedCols($$("H2"))).toEqual([]);
  });

  it("puts nothing on the page once the plugin is removed", () => {
    setTarget("addtime");
    addTorrents(10);
    const installed = dxSTable.prototype.setRowById;
    plugin.onRemove();
    dxSTable.prototype.setRowById = installed;
    expect(table.dCont[0].hasAttribute(plugin.targetAttr)).toBe(false);
    expect(document.getElementById(plugin.targetStyleId)).toBeNull();
    plugin._appliedTarget = undefined;
  });
});

describe("seedingtime highlight target setting", () => {
  const id = "webui.seedingtime.highlight_target";

  beforeEach(() => {
    $("#st_gl").remove();
    theDialogManager.items.stg = { beforeShow: null, afterShow: null, beforeHide: null, afterHide: null };
    $("<div>").attr({ id: "st_gl" }).append(
      $("<fieldset>").append($("<div>").addClass("row"))
    ).appendTo(document.body);
  });

  it("is seeded empty (whole row) so that the core saves it", () => {
    expect(plugin.targetSetting).toBe(id);
    expect(seededTarget).toBe("");
  });

  it("offers the whole row and every torrent list column, by its header", () => {
    plugin.addHighlightField();
    table.moveColumn(3, 0);
    theDialogManager.items.stg.beforeShow("stg");
    const opts = $(document.getElementById(id)).children("option")
      .map((_, o) => [[o.value, o.textContent]]).get();
    expect(opts).toEqual([
      ["", theUILang.seedingTimeHighlightRow],
      ["addtime", "Added"],
      ["name", "Name"],
      ["size", "Size"],
      ["seedingtime", "Finished"],
    ]);
  });

  it("shows the saved choice when the dialog opens", () => {
    plugin.addHighlightField();
    theWebUI.settings[id] = "addtime";
    document.getElementById(id).value = "";
    theDialogManager.items.stg.beforeShow("stg");
    expect(document.getElementById(id).value).toBe("addtime");
  });

  it("keeps a saved column that the list no longer has, rather than lose it on OK", () => {
    plugin.addHighlightField();
    theWebUI.settings[id] = "gone";
    theDialogManager.items.stg.beforeShow("stg");
    expect(document.getElementById(id).value).toBe("gone");
  });
});

describe("seedingtime highlight colour", () => {
  const yellow = "rgba(255, 196, 0, 0.4)";
  const custom = "rgba(0, 128, 255, 0.5)";
  const shipped = pluginCss.textContent;

  // The colour a cell is painted with. jsdom computes the shadow but leaves
  // var() in it, and does not inherit custom properties, so both are done
  // here as the browser does them: the nearest ancestor-or-self that sets
  // the property gives its value, else the var()'s fallback applies.
  function inherited(el, name) {
    for (; el; el = el.parentElement) {
      const value = getComputedStyle(el).getPropertyValue(name).trim();
      if (value) return value;
    }
    return "";
  }
  function paint(td) {
    const shadow = getComputedStyle(td).boxShadow;
    if (!shadow) return null;
    const m = /var\((--[\w-]+)(?:,\s*(.*))?\)\s*$/.exec(shadow);
    if (!m) return shadow;
    return inherited(td, m[1]) || (m[2] ? m[2].trim() : null);
  }

  // The colour of an old torrent in whole-row mode and in single-column mode.
  function painted() {
    setTarget("");
    addTorrents(10);
    const row = paint(cellOf($$("H7"), "seedingtime"));
    setTarget("addtime");
    const column = paint(cellOf($$("H7"), "addtime"));
    expect(paint(cellOf($$("H7"), "seedingtime"))).toBeNull();
    return { row, column };
  }

  // jsdom has no specificity and orders sheets by insertion, so a theme
  // loaded before the plugin, which only :where() lets win, is checked in a
  // browser; here the theme's rule is added after the plugin's.
  const themes = [];
  function addThemeStyle(text) {
    const el = document.createElement("style");
    el.textContent = text;
    document.head.appendChild(el);
    themes.push(el);
  }

  afterEach(() => {
    pluginCss.textContent = shipped;
    for (const el of themes.splice(0)) document.head.removeChild(el);
  });

  it("paints both modes with the default colour", () => {
    expect(painted()).toEqual({ row: yellow, column: yellow });
  });

  it("is written in one place, seedingtime.css, and nowhere else", () => {
    const count = (text) => text.split(yellow).length - 1;
    expect(count(shipped)).toBe(1);
    expect(count(plugin.targetCSS("addtime"))).toBe(0);
    expect(plugin.targetCSS("addtime")).toContain("var(--seedingtime-highlight-color)");
  });

  it("follows a colour changed in seedingtime.css in both modes", () => {
    pluginCss.textContent = shipped.split(yellow).join(custom);
    expect(painted()).toEqual({ row: custom, column: custom });
  });

  it.each([":root", "html", "body", ".stable"])("lets a theme set it on %s for both modes", (selector) => {
    addThemeStyle(`${selector} { --seedingtime-highlight-color: ${custom}; }`);
    expect(painted()).toEqual({ row: custom, column: custom });
  });
});
