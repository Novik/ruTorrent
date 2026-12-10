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

function makeTable() {
  document.body.innerHTML = "";
  const cont = document.createElement("div");
  cont.id = "List";
  document.body.appendChild(cont);
  const table = new window.dxSTable();
  table.format = (_, arr) => arr;
  table.create(cont, [
    { text: "Name", width: "200px", id: "name", type: window.TYPE_STRING },
    { text: "Size", width: "70px", id: "size", type: window.TYPE_NUMBER },
  ], "trt");
  table.syncDOMAsync = () => {};
  table._cachedBodyH = 400;
  return table;
}

// 640 rows: past the size at which string sorts bucket by first character.
// Names share prefixes, differ only in case, repeat exactly, and mix
// punctuation and digits, so every branch of the comparison is reached.
function makeRows() {
  let s = 12345;
  const rnd = () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296);
  const alphabet = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 -_.[]()";
  const rows = [];
  for (let i = 0; i < 640; i++) {
    let name;
    const r = rnd();
    if (rows.length && r < 0.15) name = rows[Math.floor(rnd() * rows.length)].name;
    else if (rows.length && r < 0.3) {
      const p = rows[Math.floor(rnd() * rows.length)].name;
      name = rnd() < 0.5 ? p.slice(0, Math.max(1, p.length - 2)) : p + alphabet[Math.floor(rnd() * alphabet.length)];
    } else if (rows.length && r < 0.38) name = rows[Math.floor(rnd() * rows.length)].name.toUpperCase();
    else {
      name = "";
      const len = 1 + Math.floor(rnd() * 10);
      for (let j = 0; j < len; j++) name += alphabet[Math.floor(rnd() * alphabet.length)];
    }
    rows.push({ id: "h" + i, name, size: Math.floor(rnd() * 8) });
  }
  return rows;
}

// The order the unoptimized table produced: primary, then secondary, then
// the row id, each through theSort.
function expectedOrder(rows, primary, reverse, secondary, secRev) {
  const by = { name: (a, b) => theSort.AlphaNumeric(a, b), size: (a, b) => theSort.Numeric(a, b) };
  const val = Object.fromEntries(rows.map((r) => [r.id, r]));
  return rows.map((r) => r.id).sort((x, y) =>
    (reverse ? -1 : 1) * by[primary](val[x][primary], val[y][primary]) ||
    (secRev ? -1 : 1) * by[secondary](val[x][secondary], val[y][secondary]) ||
    theSort.Default(x, y));
}

describe("dxSTable sort order on a list large enough to be bucketed", () => {
  const rows = makeRows();
  it.each([
    ["name", 0, "size", 0],
    ["name", 1, "size", 0],
    ["name", 0, "size", 1],
    ["name", 1, "size", 1],
    ["size", 0, "name", 0],
    ["size", 1, "name", 1],
  ])("orders by %s (reverse %i) then %s (reverse %i) as the unoptimized table did",
    (primary, reverse, secondary, secRev) => {
      const table = makeTable();
      rows.forEach((r) => table.addRowById({ name: r.name, size: r.size }, r.id, null, null));
      table.sortId = primary;
      table.reverse = reverse;
      table.sortId2 = secondary;
      table.secRev = secRev;
      table.Sort();
      expect(table.rowIDs).toEqual(expectedOrder(rows, primary, reverse, secondary, secRev));
    });
});

describe("theConverter and theFormatter output", () => {
  it("pads rounded values to the requested decimal places", () => {
    expect(theConverter.round(1.5, 2)).toBe("1.50");
    expect(theConverter.round(3, 1)).toBe("3.0");
    expect(theConverter.round(1023.999, 1)).toBe("1023.9");
    expect(theConverter.round(7.25, 0)).toBe("7");
  });

  it("formats the first column of a torrent row", () => {
    const arr = theFormatter.torrents(null, [null, 0, 1024]);
    expect(arr[0]).toBe("");
  });
});

describe("dxSTable reused rows", () => {
  it("does not write a null attribute value as the string 'null' on a reused row", () => {
    const table = makeTable();
    for (let i = 0; i < 60; i++)
      table.addRowById({ name: `n${String(i).padStart(2, "0")}`, size: i }, `r${i}`, null,
        { link: i === 59 ? null : `x${i}` });
    table.sortId = "name";
    table.Sort();
    const first = table.tBody[0].rows[0];
    expect(first.getAttribute("link")).toBe("x0");
    table.reverse = 1;
    table.Sort(); // the first <tr>, reused when rows are recycled, now shows r59
    const tr = table.tBody[0].rows[0];
    expect(tr.id).toBe("r59");
    expect(tr.hasAttribute("link")).toBe(false);
  });
});
