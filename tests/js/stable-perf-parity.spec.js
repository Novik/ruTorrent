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

const columns = () => [
  { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
  { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
];

function makeTable() {
  document.body.innerHTML = "";
  const cont = document.createElement("div");
  cont.id = "List";
  document.body.appendChild(cont);
  const table = new window.dxSTable();
  table.format = (_, arr) => arr;
  table.create(cont, columns(), "trt");
  table.syncDOMAsync = () => {};
  table._cachedBodyH = 400;
  return table;
}

function resetStringCollation(collator) {
  window._alphaCollator = collator;
  window._asciiRankTable = undefined;
  window._cachedStrComparator = null;
}

describe("dxSTable parity with the unoptimized table", () => {
  afterEach(() => resetStringCollation(undefined));

  it("paints and clears selection that a caller wrote into rowSel directly", () => {
    const table = makeTable();
    for (let i = 0; i < 5; i++)
      table.addRowById({ name: `n${i}`, size: i }, `r${i}`, null, null);
    table.refreshRows();
    table.rowSel.r2 = true;
    table.refreshSelection();
    expect(document.getElementById("r2").classList.contains("selected")).toBe(true);

    table.clearSelection();
    table.refreshSelection();
    expect(table.rowSel.r2).toBe(false);
    expect(document.getElementById("r2").classList.contains("selected")).toBe(false);
  });

  it("aligns rows created after a column move like their header cell", () => {
    const table = makeTable();
    table.addRowById({ name: "a", size: 1 }, "a", null, null);
    table.refreshRows();
    table.moveColumn(1, 0);
    table.addRowById({ name: "b", size: 2 }, "b", null, null);
    table.refreshRows();
    const cells = document.getElementById("b").cells;
    expect(cells[0].style.textAlign).toBe(table.tHeadCols[0].style.textAlign);
    expect(cells[0].style.textAlign).toBe("right");
    expect(cells[1].style.textAlign).toBe("left");
  });

  it("breaks ties on row ids compared as strings, as theSort.Default does", () => {
    const table = makeTable();
    for (const id of [9, 10, 2, 100])
      table.addRowById({ name: "same", size: 1 }, id, null, null);
    table.sortId = "name";
    table.reverse = 0;
    table.Sort();
    expect(table.rowIDs.map(String)).toEqual(["10", "100", "2", "9"]);
  });

  it("falls through to the row id when secondary values do not compare", () => {
    const table = makeTable();
    const rows = { d: Infinity, b: Infinity, c: Infinity, a: Infinity };
    for (const [id, size] of Object.entries(rows))
      table.addRowById({ name: "same", size }, id, null, null);
    table.sortId = "name";
    table.sortId2 = "size";
    table.secRev = 1;
    table.Sort();
    expect(table.rowIDs).toEqual(["a", "b", "c", "d"]);
  });

  it("sorts multi-bucket strings in descending order accurately", () => {
    const table = makeTable();
    const names = ["beta", "zeta", "alpha", "gamma", "delta"];
    names.forEach((name, i) => table.addRowById({ name, size: i }, `id${i}`, null, null));
    table.sortId = "name";
    table.reverse = 1;
    table.Sort();
    expect(table.rowIDs.map((id) => table.rowdata[id].data[0])).toEqual([
      "zeta",
      "gamma",
      "delta",
      "beta",
      "alpha",
    ]);
  });

  it("does not write a null attribute value as the string 'null'", () => {
    const table = makeTable();
    table.addRowById({ name: "a", size: 1 }, "a", null, { link: null });
    table.refreshRows();
    expect(document.getElementById("a").hasAttribute("link")).toBe(false);
  });

  it("shows later updates of a row that was added again under the same id", () => {
    const table = makeTable();
    table.addRowById({ name: "a", size: 1 }, "a", null, null);
    table.refreshRows();
    table.addRowById({ name: "a2", size: 5 }, "a", null, null);
    table.refreshRows();
    table.setValue("a", 1, 7);
    table.syncDOM();
    expect(document.getElementById("a").cells[1].textContent).toBe("7");
  });

  it.each([1, 2])("repaints a row removed and re-added before sync when the row count is %i", (count) => {
    const table = makeTable();
    table.addRowById({ name: "a", size: 1 }, "a", null, null);
    table.syncDOM();
    const tr = document.getElementById("a");

    table.removeRow("a");
    table.addRowById({ name: "a2", size: 5 }, "a", null, null);
    if (count === 2)
      table.addRowById({ name: "b", size: 2 }, "b", null, null);
    table.syncDOM();
    expect(table.tBody[0].rows).toHaveLength(count);
    expect(document.getElementById("a")).toBe(tr);
    const firstSize = tr.cells[1].textContent;

    table.setValue("a", 1, 7);
    table.syncDOM();
    expect([firstSize, tr.cells[1].textContent]).toEqual(["5", "7"]);
  });

  it("skips DOM lookups when removing a row that has never been drawn", () => {
    const table = makeTable();
    table.addRowById({ name: "a", size: 1 }, "a", null, null);
    const lookup = jest.spyOn(document, "getElementById");
    try {
      table.removeRow("a");
      expect(lookup).not.toHaveBeenCalled();
    } finally {
      lookup.mockRestore();
    }
  });

  it("only releases ids of rows still in the table body", () => {
    const table = makeTable();
    table.addRowById({ name: "a", size: 1 }, "a", null, null);
    table.addRowById({ name: "b", size: 2 }, "b", null, null);
    table.syncDOM();
    table.hideRow("a");
    table.hideRow("b");
    table.syncDOM();
    const other = document.createElement("div");
    other.id = "a";
    document.body.appendChild(other);

    table.removeRow("a");
    table.removeRow("b");
    expect(table.rows).toBe(0);
    expect(other.id).toBe("a");
  });

  it("re-measures the body height when the list grows without resize()", () => {
    const table = makeTable();
    for (let i = 0; i < 300; i++)
      table.addRowById({ name: `n${i}`, size: i }, `r${i}`, null, null);
    let height = 100;
    Object.defineProperty(table.dBody, "clientHeight", { get: () => height, configurable: true });
    table._cachedBodyH = 0;
    table.refreshRows();
    const before = table.mxi;
    height = 1000;
    table.refreshRows();
    expect(table.mxi).toBeGreaterThan(before + 30);
  });

  it("shows a reused row's own value after its previous row was updated in place", () => {
    const table = makeTable();
    for (let i = 0; i < 60; i++)
      table.addRowById({ name: `n${String(i).padStart(2, "0")}`, size: "0 B/s" }, `r${i}`, "Status_Up", null);
    table.sortId = "name";
    table.Sort();
    table.reverse = 1;
    table.Sort(); // the first <tr> now shows r59
    table.setValue("r59", 1, "5 MB/s");
    table.setIcon("r59", "Status_Error");
    table.setAttr("r59", { snubbed: "on", title: "custom" });
    table.syncDOM();
    table.reverse = 0;
    table.Sort(); // and r0 again, which never changed
    const tr = table.tBody[0].rows[0];
    expect(tr.id).toBe("r0");
    expect(tr.title).toBe("n00");
    expect(tr.cells[1].textContent).toBe("0 B/s");
    expect(tr.cells[0].querySelector(".stable-icon").className).toBe("stable-icon Status_Up");
    expect(tr.hasAttribute("snubbed")).toBe(false);
  });

  it("re-measures the row height when it changes on a live page", () => {
    const table = makeTable();
    for (let i = 0; i < 300; i++)
      table.addRowById({ name: `n${i}`, size: i }, `r${i}`, null, null);
    let rowHeight = 22;
    const spy = jest.spyOn(window.HTMLElement.prototype, "offsetHeight", "get")
      .mockImplementation(function() { return this.tagName === "TR" ? rowHeight : 0; });
    table.refreshRows();
    expect(table.TR_HEIGHT).toBe(22);
    rowHeight = 18; // "compact rows" switched on in Settings
    table.refreshRows();
    expect(table.TR_HEIGHT).toBe(18);
    spy.mockRestore();
  });

  it.each([["da"], ["nb"], ["hu"], ["hr"], ["lt"], ["cy"]])(
    "orders names as the %s collator does",
    (locale) => {
      const collator = new Intl.Collator(locale);
      resetStringCollation(collator);
      const names = ["aa1", "ab", "z", "csa", "cz", "gya", "gz", "lja", "lz", "dda", "dz", "ngx", "nz", "ya", "ib", "Aaron", "Zed"];
      const table = makeTable();
      names.forEach((name, i) => table.addRowById({ name, size: i }, `id${i}`, null, null));
      table.sortId = "name";
      table.reverse = 0;
      table.Sort();
      const expected = names.slice().sort((a, b) => collator.compare(a.toLowerCase(), b.toLowerCase()));
      expect(table.rowIDs.map((id) => table.rowdata[id].data[0])).toEqual(expected);
    },
  );
});
