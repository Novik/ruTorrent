import { readFileSync } from "fs";

// The list's rows must all have the same height (the body is virtualized on
// that assumption), so the cells use a fixed line height. Glyphs taller than
// that line (Thai marks, stacked diacritics, descenders in compact mode) then
// reach past the cell, and the cell must cut long values off sideways only.
describe("torrent list cells", () => {
  beforeAll(() => {
    const style = document.createElement("style");
    style.textContent = readFileSync("../css/stable.css", { encoding: "utf-8" });
    document.head.appendChild(style);
    document.body.innerHTML =
      '<div class="stable"><table><thead><tr><td><div>Name</div></td></tr></thead>' +
      "<tbody><tr><td><div>name</div></td><td><div>1 MB</div></td></tr></tbody></table></div>";
  });

  it("have a fixed line height", () => {
    for (const div of document.querySelectorAll("tbody td div"))
      expect(getComputedStyle(div).lineHeight).toBe("1.35");
  });

  it("cut long values off sideways but not at the top and bottom", () => {
    for (const el of document.querySelectorAll("tbody td, tbody td div")) {
      const cs = getComputedStyle(el);
      expect([el.tagName, cs.overflowX, cs.overflowY]).toEqual([el.tagName, "clip", "visible"]);
    }
  });
});
