import { readFileSync } from "fs";
window.$ = window.jQuery = require("jquery");

// The list request goes through jQuery's own XMLHttpRequest transport, so what
// a browser does with it is what these drive: an XMLHttpRequest stand-in that
// keeps the browser's rules (responseText is unreadable once responseType is
// set to anything but "" or "text"), answering each request from a queue.
const HASH = "0123456789abcdef0123456789abcdef01234567";
const HELD = "fedcba9876543210fedcba9876543210fedcba98";
const MISSING = 'Command "t.error_message" does not exist.';
let replies, sent;

class FakeXHR {
  constructor() { this.readyState = 0; this.responseType = ""; this.headers = {}; this.status = 0; }
  open(method, url) { this.method = method; this.url = url; this.readyState = 1; }
  setRequestHeader(name, value) { this.headers[name] = value; }
  overrideMimeType() {}
  getAllResponseHeaders() {
    return Object.entries(this.replyHeaders || {}).map(([k, v]) => k + ": " + v).join("\r\n");
  }
  getResponseHeader(name) {
    const key = Object.keys(this.replyHeaders || {}).find((k) => k.toLowerCase() === name.toLowerCase());
    return key ? this.replyHeaders[key] : null;
  }
  get responseText() {
    if (this.responseType !== "" && this.responseType !== "text")
      throw new DOMException("responseText is only available if responseType is '' or 'text'.", "InvalidStateError");
    return this.body;
  }
  get response() {
    if (this.responseType === "json") {
      try { return JSON.parse(this.body); } catch (e) { return null; }
    }
    return this.body;
  }
  send(data) {
    sent.push({ url: this.url, headers: this.headers, data: String(data) });
    const reply = replies.shift();
    setTimeout(() => {
      this.status = reply.status;
      this.statusText = reply.status === 200 ? "OK" : "Error";
      this.replyHeaders = Object.assign({ "Content-Type": reply.type }, reply.headers || {});
      this.body = reply.body;
      this.readyState = 4;
      (this.onload || this.onreadystatechange).call(this);
    }, 0);
  }
  abort() {}
}

function load(path, prefix = "", suffix = "") {
  const script = document.createElement("script");
  script.textContent = prefix + readFileSync(path, "utf8") + suffix;
  document.body.appendChild(script);
}
function row(name = "kept") {
  const values = Array(35).fill("0");
  values[4] = name; values[5] = "1"; values[7] = "1"; values[14] = "";
  values[25] = "/kept"; values[29] = ""; values[30] = "";
  return values;
}
// common.js wraps $.event.fix each time it loads; start every test from jQuery's own.
const jqueryEventFix = $.event.fix;
function setup(httprpc) {
  document.body.innerHTML = "";
  $.event.fix = jqueryEventFix;
  window.theWebUI = { settings: { "webui.needmessage": true }, showFlags: 0xffff, deltaTime: 1, serverDeltaTime: 1,
    systemInfo: { rTorrent: { apiVersion: 10, iVersion: 0x908, started: true, trackerStatusCommands: ["t.error_message"] } } };
  for (const path of ["../lang/en.js", "../js/common.js", "../js/rtorrent.js"]) load(path);
  if (httprpc) {
    window.__httprpc = { enabled: true };
    load("../plugins/httprpc/init.js", "(function(){var plugin=window.__httprpc;", "})();");
  }
  window.noty = jest.fn();
  theRequestManager.cid = 7;
  theRequestManager.torrents = { [HELD]: row("held") };
}
function request(uri, ...queue) {
  replies = queue;
  sent = [];
  return new Promise((resolve) => {
    const settle = (kind) => (...args) => resolve({ kind, args });
    Ajax(uri, true, settle("complete"), settle("timeout"), settle("error"));
  });
}
const xmlList = (rows) => '<?xml version="1.0" encoding="UTF-8"?>\n<methodResponse>\n<params>\n<param><value><array><data>\n' +
  rows.map(([hash, values]) => "<value><array><data>\n" + [hash, ...values].map((v) =>
    `<value><string>${v}</string></value>\n`).join("") + "</data></array></value>\n").join("") +
  "</data></array></value></param>\n</params>\n</methodResponse>\n";

let realXHR;
beforeEach(() => { realXHR = window.XMLHttpRequest; window.XMLHttpRequest = FakeXHR; });
afterEach(() => { window.XMLHttpRequest = realXHR; });

describe("through httprpc", () => {
  beforeEach(() => setup(true));

  test("the list request says it comes from a script on the page", async () => {
    const x = await request("?list=1", { status: 200, type: "application/json", body: JSON.stringify({ t: { [HASH]: row() }, cid: 8, full: 1 }) });
    expect(x.kind).toBe("complete");
    expect(sent[0].headers["X-Requested-With"]).toBe("XMLHttpRequest");
  });

  test("a failed list hands the error callback the sentence the server sent", async () => {
    const x = await request("?list=1", { status: 500, type: "text/html",
      body: "Could not reach rTorrent over XMLRPC. Is rTorrent running?", headers: { "X-rTorrent-State": "unreachable" } });
    expect(x.kind).toBe("error");
    expect(x.args[1]).toBe("Could not reach rTorrent over XMLRPC. Is rTorrent running?");
    expect(x.args[2]).toBe("unreachable");
    expect(Object.keys(theRequestManager.torrents)).toEqual([HELD]);
  });

  test("a daemon that lost a status getter is asked again without it", async () => {
    const x = await request("?action=gettrackers&hash=" + HASH,
      { status: 500, type: "text/html", body: MISSING },
      { status: 200, type: "application/json", body: JSON.stringify([["http://t/a", 1, 1, 0, 3, 0, 0, 600, 0]]) });
    expect(sent).toHaveLength(2);
    expect(sent[1].data).not.toContain("t.error_message");
    expect(x.kind).toBe("complete");
  });

  test("a JSON answer that does not parse is an error, not an empty success", async () => {
    const x = await request("?action=getuisettings", { status: 200, type: "application/json", body: '{"webui.fls.view":1,"webui.' });
    expect(x.kind).toBe("error");
    expect(x.args[0]).toContain("parsererror");
  });
});

describe("plain XML-RPC", () => {
  beforeEach(() => setup(false));

  test("the list request says it comes from a script on the page", async () => {
    const x = await request("?list=1", { status: 200, type: "text/xml", body: xmlList([[HASH, row()]]) });
    expect(x.kind).toBe("complete");
    expect(Object.keys(x.args[0].torrents)).toEqual([HASH]);
    expect(sent[0].headers["X-Requested-With"]).toBe("XMLHttpRequest");
  });

  test("a failed list hands the error callback the sentence the server sent", async () => {
    const x = await request("?list=1", { status: 502, type: "text/html", body: "Could not reach rTorrent over XMLRPC. Is rTorrent running?" });
    expect(x.kind).toBe("error");
    expect(x.args[1]).toBe("Could not reach rTorrent over XMLRPC. Is rTorrent running?");
  });

  test.each([
    ["cut off mid-answer", xmlList([[HASH, row()], [HELD, row()]]).slice(0, 300)],
    ["cut off after the first torrent", xmlList([[HASH, row()], [HELD, row()]]).split("<value><array><data>\n<value><string>" + HELD)[0]],
    ["not XML at all", "Warning: something went wrong"],
    ["an HTML page", "<!DOCTYPE html><html><body><form>Log in<br></form></body></html>"],
    ["followed by something else", xmlList([[HASH, row()]]) + "<b>notice</b>"],
    ["with an entity XML does not define", xmlList([[HASH, row("a &nbsp; b")]])],
    ["with a character XML does not allow", xmlList([[HASH, row("a &#0; b")]])],
    ["with a character XML does not allow written out", xmlList([[HASH, row("a\u0001b")]])],
    ["with ]]> in its text", xmlList([[HASH, row("a]]>b")]])],
    ["with something before its XML declaration", "\n" + xmlList([[HASH, row()]])],
  ])("an answer %s is an error and the torrents held stay", async (_name, body) => {
    const x = await request("?list=1", { status: 200, type: "text/xml", body });
    expect(x.kind).toBe("error");
    expect(x.args[0]).toContain("parsererror");
    expect(Object.keys(theRequestManager.torrents)).toEqual([HELD]);
    expect(theRequestManager.cid).toBe(7);
  });

  test("names keep the characters XML escapes, quotes and backslashes", async () => {
    const values = row("a &amp; b &lt;c&gt; &quot;d&quot; &apos;e&apos; \\f &#x41;&#127925;");
    values[25] = "/dl/a &amp; b &lt;c&gt; &quot;d&quot; &apos;e&apos; \\f &#x41;&#127925;";
    values[30] = "line1\r\nline2\rline3&#13;x";
    const body = xmlList([[HASH, values]]);
    expect(listXMLConverters["text xml"](body).parsedListXML).toBeDefined();
    const x = await request("?list=1", { status: 200, type: "text/xml", body });
    expect(x.kind).toBe("complete");
    const t = x.args[0].torrents[HASH];
    expect(t.name).toBe("a & b <c> \"d\" 'e' \\f A\u{1F3B5}");
    expect(t.comment).toBe("line1\nline2\nline3\rx");
    expect(t.save_path).toBe("/dl");
  });
  test("a closing tag of the same length but another type is an error and the torrents held stay", async () => {
    const body = xmlList([[HASH, row()]]).replace("<value><string>kept</string>", "<value><string>kept</strong>");
    expect(body).toContain("kept</strong>");
    const x = await request("?list=1", { status: 200, type: "text/xml", body });
    expect(x.kind).toBe("error");
    expect(Object.keys(theRequestManager.torrents)).toEqual([HELD]);
    expect(theRequestManager.cid).toBe(7);
  });

  test("a value with spaces around it reads trimmed, as the document path reads it", async () => {
    const values = row("  padded  ");
    values[25] = "/kept/padded";
    const body = xmlList([[HASH, values]]);
    expect(listXMLConverters["text xml"](body).parsedListXML).toBeDefined();
    const x = await request("?list=1", { status: 200, type: "text/xml", body });
    expect(x.kind).toBe("complete");
    expect(x.args[0].torrents[HASH].name).toBe("padded");
    expect(x.args[0].torrents[HASH].save_path).toBe("/kept");
  });

  test("an answer to another request is not read as a list, even one shaped like it", async () => {
    const seen = [];
    rTorrentStub.prototype.xlisttest = function() { this.content = "<?xml version=\"1.0\"?><methodCall><methodName>f.multicall</methodName></methodCall>"; };
    rTorrentStub.prototype.xlisttestResponse = function(data) {
      seen.push((data && data.nodeType === 9) ? data.documentElement.nodeName : "not a document");
      return {};
    };
    try {
      const x = await request("?action=xlisttest", { status: 200, type: "text/xml", body: xmlList([[HASH, row()]]) });
      expect(x.kind).toBe("complete");
      expect(seen).toEqual(["methodResponse"]);
    } finally {
      delete rTorrentStub.prototype.xlisttest;
      delete rTorrentStub.prototype.xlisttestResponse;
    }
  });

  test("a row with no values is refused as master refuses it", async () => {
    const body = xmlList([[HASH, row()]]).replace("<param><value><array><data>\n", "<param><value><array><data>\n<value><array><data/></array></value>\n");
    const x = await request("?list=1", { status: 200, type: "text/xml", body });
    expect(x.kind).toBe("error");
    expect(Object.keys(theRequestManager.torrents)).toEqual([HELD]);
  });

  test("a plugin that reads the list document itself still gets the document", async () => {
    const seen = [];
    const core = rTorrentStub.prototype.listParseXML;
    rTorrentStub.prototype.listParseXML = function(xml) {
      seen.push(xml.documentElement.nodeName);
      return core.call(this, xml);
    };
    try {
      const x = await request("?list=1", { status: 200, type: "text/xml", body: xmlList([[HASH, row()]]) });
      expect(x.kind).toBe("complete");
      expect(seen).toEqual(["methodResponse"]);
    } finally {
      rTorrentStub.prototype.listParseXML = core;
    }
  });
});
