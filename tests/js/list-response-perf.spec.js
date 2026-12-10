import { readFileSync } from "fs";

window.$ = window.jQuery = require("jquery");

function loadStack() {
  document.body.innerHTML = "";
  window.theWebUI = {
    settings: { "webui.needmessage": true },
    showFlags: 0xffff,
    systemInfo: { rTorrent: { apiVersion: 10, iVersion: 0x908, started: true } },
  };
  for (const src of ["../lang/en.js", "../js/common.js", "../js/rtorrent.js"]) {
    const el = document.createElement("script");
    el.textContent = readFileSync(src, { encoding: "utf-8" });
    document.body.appendChild(el);
  }
  window.theRequestManager.cid = 0;
  window.theRequestManager.torrents = {};
}

describe("rTorrentStub list parsing optimizations", () => {
  beforeEach(() => {
    loadStack();
  });

  it("reads an XMLRPC list answer from its text, including XML entities and empty tags", () => {
    const hash = "a".repeat(40);
    const fields = [
      hash,
      "1", "0", "1", "1",
      "Rock &amp; Roll &lt;2026&gt; &quot;Live&quot; &#39;Mix&#39;",
      "1048576", "4", "4", "1048576", "2097152", "2000", "1024", "0", "262144",
      "music%2Frock", "2", "10", "5", "3", "0", "2", "1700000100", "0", "0", "0",
      "/data/music/Rock &amp; Roll &lt;2026&gt; &quot;Live&quot; &#39;Mix&#39;",
      "1700000000", "1", "1", "", "VRS24mrkerhello%20world", "500000000", "0", "0", "1",
    ];
    const xmlStr =
      '<?xml version="1.0" encoding="UTF-8"?><methodResponse><params><param><value><array><data>' +
      "<value><array><data>" +
      fields.map((v) => (v === "" ? "<value><string/></value>" : `<value><string>${v}</string></value>`)).join("") +
      "</data></array></value>" +
      "</data></array></value></param></params></methodResponse>";

    const stub = new window.rTorrentStub("?list=1");
    const res = stub.getResponse(window.listXMLConverters["text xml"](xmlStr));

    expect(stub.isError()).toBe(0);
    expect(Object.keys(res.torrents)).toEqual([hash]);
    const trt = res.torrents[hash];
    expect(trt.name).toBe('Rock & Roll <2026> "Live" \'Mix\'');
    expect(trt.save_path).toBe("/data/music");
    expect(trt.label).toBe("music/rock");
    expect(trt.comment).toBe("hello world");
    expect(trt.size).toBe(1048576);
    expect(trt.done).toBe(1000);
    expect(trt.peers).toBe("2 (15)");
    expect(trt.seeds).toBe("3 (15)");
  });

  it("hands a fault to the document path and reports it", () => {
    const faultXml =
      '<?xml version="1.0"?><methodResponse><fault><value><struct>' +
      "<member><name>faultCode</name><value><int>-506</int></value></member>" +
      "<member><name>faultString</name><value><string>Method not defined</string></value></member>" +
      "</struct></value></fault></methodResponse>";

    const stub = new window.rTorrentStub("?list=1");
    stub.getResponse(window.listXMLConverters["text xml"](faultXml));
    expect(stub.xmlRPCFault).toBe(true);
    expect(stub.isError()).toBeGreaterThan(0);
    expect(stub.faultString[0]).toContain("Method not defined");
  });

  it("leaves the held list untouched when one entry of a full list is invalid", () => {
    const goodHash = "1".repeat(40);
    const badHash = "2".repeat(40);
    const goodRow = Array(35).fill("0");
    goodRow[4] = "good";
    goodRow[5] = "1024";
    goodRow[7] = "1";
    goodRow[25] = "/dl/good";
    goodRow[29] = "";
    goodRow[30] = "";

    const stub = new window.rTorrentStub("?list=1");
    const res = stub.listResponse({
      t: { [goodHash]: goodRow, [badHash]: ["only-one"] },
      cid: 42,
      full: 1,
    });
    expect(res).toBeUndefined();
    expect(stub.invalidListResponse).toBe(true);
    expect(window.theRequestManager.cid).toBe(0);
    expect(window.theRequestManager.torrents).toEqual({});
  });

  it("calls plugin handlers only for a list it admits, with that list already held", () => {
    const goodHash = "1".repeat(40);
    const badHash = "2".repeat(40);
    const goodRow = Array(35).fill("0");
    goodRow[4] = "good";
    goodRow[7] = "1";
    goodRow[25] = "/dl/good";
    goodRow[29] = "";
    goodRow[30] = "";
    const seen = [];
    window.theRequestManager.addRequest("trt", null, (hash) => {
      const held = window.theRequestManager.torrents[hash];
      seen.push(hash + ":" + (held ? held[4] : "absent"));
    });

    let stub = new window.rTorrentStub("?list=1");
    expect(stub.listResponse({ t: { [goodHash]: goodRow, [badHash]: ["only-one"] }, cid: 42, full: 1 })).toBeUndefined();
    expect(seen).toEqual([]);

    stub = new window.rTorrentStub("?list=1");
    expect(stub.listResponse({ t: { [goodHash]: goodRow }, cid: 43, full: 1 })).toBeDefined();
    expect(seen).toEqual([goodHash + ":good"]);
  });

  it("reads a comment or label that is not text as before", () => {
    const hash = "3".repeat(40);
    const row = Array(35).fill("0");
    row[4] = "n";
    row[7] = "1";
    row[25] = "/dl/n";
    row[29] = "";
    row[30] = 5;
    row[14] = 0;
    const stub = new window.rTorrentStub("?list=1");
    const t = stub.listResponse({ t: { [hash]: row }, cid: 44, full: 1 }).torrents[hash];
    expect(t.comment).toBe("");
    expect(t.label).toBe("0");
  });

  it.each([null, true, {}, ["1"]])("refuses a full row with a cell that is %p", (cell) => {
    const hash = "4".repeat(40);
    const row = Array(35).fill("0");
    row[4] = "n";
    row[7] = "1";
    row[25] = "/dl/n";
    row[29] = "";
    row[10] = cell;
    const stub = new window.rTorrentStub("?list=1");
    expect(stub.listResponse({ t: { [hash]: row }, cid: 45, full: 1 })).toBeUndefined();
    expect(stub.invalidListResponse).toBe(true);
    expect(window.theRequestManager.torrents).toEqual({});
  });
});
