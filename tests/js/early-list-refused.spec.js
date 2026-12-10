import { readFileSync } from "fs";

describe("index.html speculative list request", () => {
  it("forgets a stored list body the server refuses", async () => {
    // With httprpc disabled (the disabled-plugin gate answers 403) the stored
    // body would otherwise be posted again on every page load.
    const doc = new DOMParser().parseFromString(readFileSync("../index.html", "utf-8"), "text/html");
    const inline = [...doc.head.querySelectorAll("script:not([src]):not([type=module])")].map((s) => s.textContent);
    sessionStorage.setItem("rutorrent_list_body", "mode=list&cmd=x");
    localStorage.setItem("rutorrent_list_body", "mode=list&cmd=x");
    const origFetch = window.fetch;
    window.fetch = jest.fn((url) => Promise.resolve({
      ok: !String(url).includes("httprpc"),
      status: String(url).includes("httprpc") ? 403 : 200,
      statusText: "",
      headers: { forEach() {} },
      text: () => Promise.resolve(""),
    }));
    try {
      for (const code of inline) window.eval(code);
      await window.__earlyFetch["POST:plugins/httprpc/action.php"].rawText;
      await new Promise((r) => setTimeout(r, 0));
      expect(sessionStorage.getItem("rutorrent_list_body")).toBeNull();
      expect(localStorage.getItem("rutorrent_list_body")).toBeNull();
    } finally {
      window.fetch = origFetch;
    }
  });
});
