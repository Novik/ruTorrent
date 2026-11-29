import { readFileSync } from "fs";

window.$ = require("jquery");
window.rSpeedGraph = function () {};
window.Timer = function () {};
for (const src of ["../lang/en.js", "../js/common.js", "../js/stable.js", "../js/rtorrent.js", "../js/webui.js"]) {
  const script = document.createElement("script");
  script.textContent = readFileSync(src, "utf8").replace(
    /\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/,
    ""
  );
  document.body.appendChild(script);
}

const HASH = "A".repeat(40);
const SECOND = "B".repeat(40);
const URL = "http://tracker.example.invalid/announce";
const STATUS = ["t.success_counter", "t.failed_counter", "t.success_time_last", "t.failed_time_last"];
const MESSAGES = ["t.error_message", "t.warning_message"];
const PLUGIN = "t.scrape_counter=";
const original = theRequestManager.trk.commands.slice();
const makeStub = () => new rTorrentStub("?action=gettrackers&hash=" + HASH);
const rpcValues = (stub) => stub.commands[0].params.map(({ value }) => value);
const row = (url, enabled, ...status) => [url, 1, enabled, 0, 0, 0, 0, 600, 0, ...status];

beforeEach(() => {
  document.body.innerHTML = '<span id="ts-label">Tracker status</span><span id="ts" class="det"></span>';
  theRequestManager.trk.commands = original.slice();
  theRequestManager.trk.handlers = [];
  theWebUI.systemInfo = { rTorrent: { trackerStatusCommands: [...STATUS, ...MESSAGES] } };
  theWebUI.dID = HASH;
  theWebUI.trackerRequest = null;
  theWebUI.trackers = {};
  theWebUI.torrents = {
    [HASH]: { msg: "Tracker: [original https://tracker.test/status]", comment: "" },
    [SECOND]: { msg: "Tracker: [another status]", comment: "" },
  };
});

test("appends known tracker commands only to the selected torrent request", () => {
  const classic = [HASH, "", ...original];
  theWebUI.systemInfo.rTorrent.trackerStatusCommands = [];
  expect(rpcValues(makeStub())).toEqual(classic);
  theWebUI.systemInfo.rTorrent.trackerStatusCommands = STATUS;
  expect(rpcValues(makeStub())).toEqual([...classic, ...STATUS.map((name) => name + "=")]);
  const bulk = new rTorrentStub("?action=getalltrackers&hash=" + HASH);
  expect(rpcValues(bulk)).toEqual(classic);
});

test("the tracker column renders the real daemon failure as text with its full tooltip", () => {
  const stub = makeStub();
  const xml = new DOMParser().parseFromString(readFileSync("js/tracker-status-response.xml", "utf8"), "text/xml");
  const tracker = stub.getResponse(xml)[HASH][0];
  const status = "Error: v6 : Could not resolve hostname  |  v4 : Could not resolve hostname";
  expect(tracker.status).toBe(status);

  const trackerColumn = theWebUI.tables.trk.columns.find(({ id }) => id === "status");
  const table = Object.create(dxSTable.prototype);
  table.dCont = $('<div id="trk"><table><colgroup><col></colgroup><thead><tr><td></td></tr></thead><tbody></tbody></table></div>');
  table.colsdata = [{ ...trackerColumn, enabled: true }];
  table.colOrder = [0];
  table.rowdata = { tracker: { fmtdata: [tracker.status] } };
  const cell = table.createRow([tracker.status], "tracker", null).cells[0];
  expect(trackerColumn.text).toBe("Status");
  expect(cell.textContent).toBe(status);
  expect(cell.title).toBe(status);
});

test("renders markup in a tracker message as text", () => {
  const hostile = '<img src=x onerror="window.__xss=1"><script>window.__xss=2</script>" onmouseover="window.__xss=3';
  const trackers = makeStub().gettrackersResponse([
    row(URL, 1, 0, 1, 0, 240, hostile, ""),
    row(URL, 1, 1, 0, 240, 0, "", hostile),
  ])[HASH];
  const trackerColumn = theWebUI.tables.trk.columns.find(({ id }) => id === "status");
  for (const { status } of trackers) {
    const table = Object.create(dxSTable.prototype);
    table.dCont = $('<div id="trk"><table><colgroup><col></colgroup><thead><tr><td></td></tr></thead><tbody></tbody></table></div>');
    table.colsdata = [{ ...trackerColumn, enabled: true }];
    table.colOrder = [0];
    table.rowdata = { tracker: { fmtdata: [status] } };
    const cell = table.createRow([status], "tracker", null).cells[0];
    document.body.appendChild(cell);
    expect(status).toContain(hostile);
    expect(cell.textContent).toBe(status);
    expect(cell.title).toBe(status);
    expect(cell.querySelectorAll("img, script, [onerror], [onmouseover]")).toHaveLength(0);
  }
  expect(window.__xss).toBeUndefined();
});

test("uses the latest result, with disabled tracker and zero attempts taking precedence", () => {
  const hostile = '<img src=x onerror=alert(1)>';
  const data = makeStub().gettrackersResponse([
    row(URL, "0", "0", "1", "0", "240", "old error", ""),
    row(URL, "1", "0", "0", "0", "0", "", ""),
    row(URL, "1", "2", "1", "200", "240", hostile, "old warning"),
    row(URL, "1", "2", "1", "240", "200", "old error", hostile),
    row(URL, "1", "2", "1", "240", "200", "old error", ""),
    row(URL, "1", "2", "1", "240", "240", "same-second error", ""),
  ]);
  expect(data[HASH].map(({ status }) => status)).toEqual([
    "Disabled", "Not announced", "Error: " + hostile,
    "Warning: " + hostile, "Working", "Working",
  ]);

  const table = Object.create(dxSTable.prototype);
  expect(table.setCellText($("<div>"), TYPE_STRING, data[HASH][2].status).find("img")).toHaveLength(0);
});

test("keeps plugin positions and can read an older daemon without message fields", () => {
  const pluginResponse = jest.fn();
  theRequestManager.addRequest("trk", PLUGIN, pluginResponse);
  theWebUI.systemInfo.rTorrent.trackerStatusCommands = STATUS;
  const stub = makeStub();
  expect(rpcValues(stub)).toEqual([
    HASH, "", ...original, PLUGIN, ...STATUS.map((name) => name + "="),
  ]);
  const trackers = stub.gettrackersResponse([row(URL, 1, "plugin value", 1, 1, 100, 900)])[HASH];
  expect(pluginResponse).toHaveBeenCalledWith(HASH, trackers[0], "plugin value");
  expect(trackers[0].status).toBe("Error");
  expect(makeStub().gettrackersResponse([row(URL, 1, 3)])[HASH][0].status).toBeUndefined();
});

test("reads a warning getter even when the daemon does not list the error getter", () => {
  theWebUI.systemInfo.rTorrent.trackerStatusCommands = [...STATUS, "t.warning_message"];
  const tracker = makeStub().gettrackersResponse([row(URL, 1, 1, 0, 240, 0, "retry later")])[HASH][0];
  expect(tracker.status).toBe("Warning: retry later");
});

test("offers only the selected torrent's failures and clears the tooltip after a selection change", () => {
  const details = makeStub().gettrackersResponse([
    row(URL, 1, 0, 1, 0, 240, "<b>offline</b>", ""),
    row("http://good.test/announce", 1, 1, 0, 240, 0, "", "old warning"),
    row("http://disabled.test/announce", 0, 0, 1, 0, 240, "offline", ""),
  ]);
  theWebUI.getTable = () => ({ updateRows() {}, clearRows() {} });
  theWebUI.addTrackers(details);
  expect($("#ts").text()).toBe(theWebUI.torrents[HASH].msg);
  expect($("#ts a").attr("href")).toBe("https://tracker.test/status");
  expect($("#ts").attr("title")).toBe("1 of 3 trackers failed\n" + URL + " — Error: <b>offline</b>");
  expect($("#ts b")).toHaveLength(0);
  theWebUI.torrents[HASH].msg = "";
  theWebUI.updateDetails();
  expect($("#ts").text()).toBe("");
  expect($("#ts-label").attr("title")).toContain("1 of 3 trackers failed");
  theWebUI.dID = SECOND;
  theWebUI.updateDetails();
  expect($("#ts").attr("title")).toBeUndefined();
  expect($("#ts-label").attr("title")).toBeUndefined();
  theWebUI.dID = HASH;
  theWebUI.updateDetails();
  theWebUI.clearDetails();
  expect($("#ts").attr("title")).toBeUndefined();
  expect($("#ts-label").attr("title")).toBeUndefined();
});

test("keeps the newest applied detail when the same torrent's requests finish out of order", () => {
  const stub = makeStub();
  const failed = () => stub.gettrackersResponse([row(URL, 1, 0, 1, 0, 240, "offline", "")]);
  const working = () => stub.gettrackersResponse([row(URL, 1, 1, 0, 500, 0, "", "")]);
  const replies = [];
  const request = jest.spyOn(theWebUI, "request").mockImplementation((_query, callback) => {
    replies.push((data) => {
      if (Array.isArray(callback))
        callback[0].call(callback[1], data, callback[2]);
      else
        callback(data);
    });
  });
  const table = { updateRows: jest.fn(), clearRows: jest.fn() };
  theWebUI.getTable = () => table;
  try {
    theWebUI.getTrackers(HASH, true);
    theWebUI.getTrackers(HASH, true);
    theWebUI.getTrackers(HASH, true);
    replies[0](failed());
    expect(theWebUI.trackers[HASH][0].status).toBe("Error: offline");
    replies[2](working());
    replies[1](failed());
    expect(table.updateRows).toHaveBeenCalledTimes(2);
    expect(theWebUI.trackers[HASH][0].status).toBe("Working");
    expect($("#ts-label").attr("title")).toBeUndefined();

    theWebUI.getTrackers(HASH, true);
    theWebUI.getTrackers(HASH);
    replies[3](failed());
    expect(theWebUI.trackers[HASH][0].status).toBe("Working");
    replies[4](failed());
    expect(theWebUI.trackers[HASH][0].status).toBe("Error: offline");

    theWebUI.getTrackers(HASH, true);
    theWebUI.clearDetails();
    replies[5](working());
    expect(theWebUI.trackers[HASH][0].status).toBe("Error: offline");
    expect($("#ts-label").attr("title")).toBeUndefined();
  } finally {
    request.mockRestore();
  }
});

test("uses the same optional request suffix through httprpc", () => {
  const oldXMLRPCMountPoint = theURLs.XMLRPCMountPoint;
  const origGetTrackers = rTorrentStub.prototype.gettrackers;
  window.plugin = { enabled: true };
  const script = document.createElement("script");
  script.textContent = readFileSync("../plugins/httprpc/init.js", "utf8");
  document.body.appendChild(script);
  try {
    theRequestManager.addRequest("trk", PLUGIN, () => {});
    const stub = makeStub();
    const params = new URLSearchParams(stub.content);
    expect(params.get("mode")).toBe("trk");
    expect(params.getAll("cmd")).toEqual([PLUGIN, ...[...STATUS, ...MESSAGES].map((name) => name + "=")]);
    const tracker = stub.gettrackersResponse([row(URL, 1, "plugin value", 0, 1, 0, 240, "offline", "")])[HASH][0];
    expect(tracker.status).toBe("Error: offline");
    theWebUI.systemInfo.rTorrent.trackerStatusCommands = [];
    expect(makeStub().content).toBe("mode=trk&hash=" + HASH + "&cmd=" + encodeURIComponent(PLUGIN));
  } finally {
    theURLs.XMLRPCMountPoint = oldXMLRPCMountPoint;
    rTorrentStub.prototype.gettrackers = origGetTrackers;
  }
});
