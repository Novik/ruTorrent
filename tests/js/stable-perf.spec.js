import { readFileSync } from "fs";

window.$ = window.jQuery = require("jquery");
window.theWebUI = {
  settings: {
    "webui.normalize_torrent_name": 0,
    "webui.timeformat": 0,
    "webui.dateformat": 0,
  },
  sizeDecimalPlaces: () => 2,
};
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

function makeRealTable(columns) {
  const cont = document.createElement("div");
  cont.id = "List";
  document.body.appendChild(cont);
  const table = new window.dxSTable();
  table.format = (_, arr) => arr;
  table.create(cont, columns, "trt");
  return table;
}

describe("dxSTable large-list performance optimizations", () => {
  beforeEach(() => {
    document.body.innerHTML = "";
  });

  it("sets syncDOMHandlers.lazy in setLazy() and suppresses rAF until cleared", () => {
    const cols = [
      { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
      { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
    ];
    const table = makeRealTable(cols);
    const rafSpy = jest.spyOn(window, "requestAnimationFrame").mockImplementation(() => 1);

    table.setLazy(true);
    expect(table.syncDOMHandlers.lazy).toBe(true);
    table.addRowById({ name: "a", size: 10 }, "r1", "Status_Up", null);
    table.addRowById({ name: "b", size: 20 }, "r2", "Status_Up", null);
    expect(rafSpy).not.toHaveBeenCalled();

    table.setLazy(false);
    expect(table.syncDOMHandlers.lazy).toBe(false);
    expect(table.syncDOMHandlers.debounce.timeoutId).not.toBe(0);

    clearTimeout(table.syncDOMHandlers.throttle.timeoutId);
    clearTimeout(table.syncDOMHandlers.debounce.timeoutId);
    rafSpy.mockRestore();
  });

  it("formats rows lazily when rendered rather than eagerly during addRow()", () => {
    const cols = [
      { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
      { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
    ];
    const table = makeRealTable(cols);
    const fmtSpy = jest.fn((_, arr) => arr);
    table.format = fmtSpy;
    table.syncDOMAsync = () => {};

    for (let i = 0; i < 200; i++) {
      table.addRowById({ name: `Item ${i}`, size: i * 100 }, `row_${i}`, "Status_Up", null);
    }
    expect(fmtSpy).not.toHaveBeenCalled();

    table._cachedBodyH = 100;
    table.refreshRows();
    const domCount = table.tBody[0].rows.length;
    expect(domCount).toBeGreaterThan(0);
    expect(domCount).toBeLessThan(50);
    expect(fmtSpy).toHaveBeenCalledTimes(domCount);
  });

  it("marks sort columns dirty without formatting unformatted rows in setValue()", () => {
    const cols = [
      { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
      { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
    ];
    const table = makeRealTable(cols);
    const fmtSpy = jest.fn((_, arr) => arr);
    table.format = fmtSpy;
    table.syncDOMAsync = () => {};
    table.sortId = "size";

    table.addRowById({ name: "a", size: 10 }, "r1", "Status_Up", null);
    table.addRowById({ name: "b", size: 20 }, "r2", "Status_Up", null);
    table.pendingSync = {};
    expect(fmtSpy).not.toHaveBeenCalled();

    table.setValue("r1", 1, 50);
    expect(fmtSpy).not.toHaveBeenCalled();
    expect(table.pendingSync.dirtyCols[1]).toBe(1);

    table.syncDOM();
    expect(table.rowIDs).toEqual(["r2", "r1"]);
  });

  it("avoids scanning all rowIDs via document.getElementById in setBodyState()", () => {
    const cols = [
      { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
      { text: "Done", width: "100px", id: "done", type: window.TYPE_PROGRESS },
    ];
    const table = makeRealTable(cols);
    table.syncDOMAsync = () => {};
    for (let i = 0; i < 100; i++) {
      table.addRowById({ name: `T${i}`, done: 500 }, `h_${i}`, "Status_Up", null);
    }
    table._cachedBodyH = 100;
    table.refreshRows();

    const getByIdSpy = jest.spyOn(document, "getElementById");
    table.setBodyState("visible");
    expect(getByIdSpy).not.toHaveBeenCalled();

    table.setBodyState("hidden");
    table.setBodyState("visible");
    expect(getByIdSpy).not.toHaveBeenCalled();
    getByIdSpy.mockRestore();
  });

  it("sorts strings, numbers, and peers accurately and filters in one pass via applyFilter()", () => {
    const cols = [
      { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
      { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
      { text: "Peers", width: "60px", id: "peers", type: window.TYPE_PEERS },
    ];
    const table = makeRealTable(cols);
    table.syncDOMAsync = () => {};

    const names = ["Ubuntu.iso", "alpha-1", "alpha_2", "alpha.3", "Café.iso", "Über.iso", "debian.iso", "[ISO] Fedora.iso"];
    names.forEach((name, i) => {
      table.addRowById({ name, size: (names.length - i) * 100, peers: `${i % 3} (${10 - i})` }, `id_${i}`, "Status_Up", null);
    });

    table.sortId = "name";
    table.reverse = 0;
    table.Sort();
    const expected = names.slice().sort((a, b) => a.toLowerCase().localeCompare(b.toLowerCase()));
    expect(table.rowIDs.map((id) => table.rowdata[id].data[0])).toEqual(expected);

    table.sortId = "peers";
    table.reverse = 0;
    table.Sort();
    expect(table.rowdata[table.rowIDs[0]].data[2]).toBe("0 (4)");
    expect(table.rowdata[table.rowIDs[table.rowIDs.length - 1]].data[2]).toBe("2 (8)");

    const changed = table.applyFilter((id) => table.rowdata[id].data[1] >= 500);
    expect(changed).toBe(true);
    expect(table.viewRows).toBe(4);
    expect(table.applyFilter(null)).toBe(true);
    expect(table.viewRows).toBe(names.length);
  });

  it("recycles attached tr elements in place on refreshRows()", () => {
    const cols = [
      { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
      { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
    ];
    const table = makeRealTable(cols);
    table.syncDOMAsync = () => {};

    for (let i = 0; i < 60; i++) {
      table.addRowById({ name: `Row ${String(i).padStart(2, "0")}`, size: i }, `r_${i}`, "Status_Up", { "data-idx": String(i) });
    }
    table._cachedBodyH = 100;
    table.refreshRows();
    const initialNodes = Array.from(table.tBody[0].rows);
    expect(initialNodes.length).toBeGreaterThan(0);

    // Reverse sort replaces all visible row IDs while keeping the same row count
    table.sortId = "size";
    table.reverse = 1;
    table.Sort();
    const recycledNodes = Array.from(table.tBody[0].rows);
    expect(recycledNodes.length).toBe(initialNodes.length);
    for (let i = 0; i < initialNodes.length; i++) {
      expect(recycledNodes[i]).toBe(initialNodes[i]);
    }
    expect(recycledNodes[0].id).toBe("r_59");
    expect(recycledNodes[0].getAttribute("data-idx")).toBe("59");
    expect(recycledNodes[0].cells[0].textContent).toContain("Row 59");
  });
});
