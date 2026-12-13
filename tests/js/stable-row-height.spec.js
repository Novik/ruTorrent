import { readFileSync } from "fs";

window.$ = window.jQuery = require("jquery");
window.theWebUI = { settings: {}, sizeDecimalPlaces: () => 2 };
for (const src of [
  "../lang/en.js",
  "../js/browser.js",
  "../js/common.js",
  "../js/objects.js",
  "../js/stable.js",
]) {
  const el = document.createElement("script");
  el.textContent = readFileSync(src, { encoding: "utf-8" });
  document.head.appendChild(el);
}

const ROW = 22;
const TALL = 25;

// 2000 rows, of which r1000-r1009 are drawn taller than the rest, as a name
// in a fallback font with a taller line box is.
function makeTable() {
  document.body.innerHTML = "";
  const cont = document.createElement("div");
  document.body.appendChild(cont);
  const table = new window.dxSTable();
  table.format = (_, arr) => arr;
  table.create(cont, [
    { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
    { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
  ], "trt");
  table.syncDOMAsync = () => {};
  table._cachedBodyH = 400;
  for (let i = 0; i < 2000; i++)
    table.addRowById({ name: `n${String(i).padStart(4, "0")}`, size: i }, `r${i}`, null, null);
  return table;
}

// rows refreshRows() draws above the first visible one
const extra = (table) => (table.noDelayingDraw ? 16 : 4);
const tall = (id) => /^r100\d$/.test(id);

describe("dxSTable row height", () => {
  let spy;
  beforeEach(() => {
    spy = jest.spyOn(window.HTMLElement.prototype, "offsetHeight", "get")
      .mockImplementation(function() {
        return this.tagName === "TR" && this.id ? (tall(this.id) ? TALL : ROW) : 0;
      });
  });
  afterEach(() => spy.mockRestore());

  const state = (table) => ({
    mni: table.mni,
    tpad: table._tpadEl.style.height,
    bpad: table._bpadEl.style.height,
    first: table.tBody[0].rows[0].id,
  });

  it("keeps the list where it is when a taller row reaches the top", () => {
    const table = makeTable();
    table.refreshRows();
    // scroll so that the window starts at r1000, then redraw twice at the
    // same position, as a scroll followed by an update tick does
    table.scrollTop = (1000 + extra(table)) * ROW;
    table.refreshRows();
    const before = state(table);
    expect(before.first).toBe("r1000");
    table.refreshRows();
    expect(state(table)).toEqual(before);
    expect(table.TR_HEIGHT).toBe(ROW);
  });

  it("pads the list by the same height whichever row is drawn first", () => {
    const table = makeTable();
    const pads = [];
    // 954: the taller rows are at the bottom of the window; 1000 and 1004:
    // at its top; 990: in its middle; 1010: past it
    const windows = [];
    for (const first of [954, 990, 1000, 1004, 1010]) {
      table.scrollTop = (first + extra(table)) * ROW;
      // each refresh measures the rows the one before it drew
      for (let i = 0; i < 3; i++) table.refreshRows();
      pads.push([table.mni, parseFloat(table._tpadEl.style.height) / table.mni]);
      const rows = table.tBody[0].rows;
      windows.push([rows[0].id, rows[rows.length - 1].id].map(tall));
    }
    expect(windows).toEqual([[false, true], [false, false], [true, false], [true, false], [false, false]]);
    expect(pads).toEqual([[954, ROW], [990, ROW], [1000, ROW], [1004, ROW], [1010, ROW]]);
  });
});
