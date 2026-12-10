import { readFileSync } from "fs";

describe("index.html early startup requests", () => {
  it("carry the browser_timezone cookie", () => {
    // getplugins.php caches the settings object with the timezone it reads
    // from this cookie, and the history plugin formats notification times
    // with it, so the cookie has to exist before the first request leaves.
    const html = readFileSync("../index.html", "utf-8");
    const doc = new DOMParser().parseFromString(html, "text/html");
    const inline = [...doc.head.querySelectorAll("script:not([src]):not([type=module])")].map((s) => s.textContent);
    const seen = [];
    window.fetch = jest.fn(() => {
      seen.push(document.cookie);
      return new Promise(() => {});
    });
    for (const code of inline) window.eval(code);
    expect(window.fetch).toHaveBeenCalled();
    for (const c of seen) expect(c).toMatch(/(^|; )browser_timezone=[^;]+/);
  });
});
