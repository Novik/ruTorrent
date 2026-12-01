import { readFileSync } from "fs";

window.$ = require("jquery");

// Run the real table, WebUI and tracklabels plugin together.
// This fixture creates its own table, so the application's bootstrap stays idle.
function loadScript(src) {
  const script = document.createElement("script");
  const source = readFileSync(src, "utf8");
  script.textContent = src === "../js/webui.js" ?
    source.replace(/\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/, "") : source;
  document.body.appendChild(script);
}

for (const src of ["../lang/en.js", "../js/common.js", "../js/stable.js", "../js/graph.js", "../js/rtorrent.js", "../js/webui.js"]) {
  loadScript(src);
}

window.thePlugins = { isInstalled: () => false };
window.plugin = {
  loadLang() {},
  canChangeColumns: () => true,
  canChangeMenu: () => true,
  allStuffLoaded: true,
  enabled: true,
};
const tables = {};
Object.assign(window.theWebUI, {
  resource: {},
  getTable: (id) => tables[id],
  categoryList: {
    refreshPanel: { plabel: () => [] },
    contextMenuEntries: () => [],
    rescan() {},
    refreshAndSyncPanel() {},
  },
});
loadScript("../plugins/tracklabels/init.js");

const HASH = "E47249CE09FEE3AD99A38C6AEC5666E2FF134C64";
const COLUMNS = [
  { text: "Name", width: 200, id: "name", type: window.TYPE_STRING, enabled: true },
  { text: "Ratio", width: 60, id: "ratio", type: window.TYPE_STRING, enabled: true },
  { text: "Tracker", width: 100, id: "tracker", type: window.TYPE_STRING, enabled: true },
];

// A real dxSTable minus create(): the getters it reads (cols, tBody, ...) are
// served by this markup. Every sync is run by hand, so the throttled
// syncDOMAsync is a no-op.
function torrentTable(firstId) {
  const dCont = window.$(
    "<div id='trt' class='stable'>" +
      "<table><colgroup></colgroup><thead><tr></tr></thead><tbody></tbody></table>" +
    "</div>"
  );
  const ids = COLUMNS.map((c) => c.id);
  const first = ids.indexOf(firstId);
  const colOrder = [first, ...ids.map((_, i) => i).filter((i) => i !== first)];
  for (let i = 0; i < COLUMNS.length; i++) {
    dCont.find("colgroup").append(window.$("<col>"));
    dCont.find("thead tr").append(window.$("<td>").css("text-align", "left"));
  }
  document.body.replaceChildren(dCont[0]);

  const table = Object.create(window.dxSTable.prototype);
  table.created = true;
  table.dCont = dCont;
  table.colOrder = colOrder;
  table.colsdata = colOrder.map((i) => COLUMNS[i]);
  table.ids = ids;
  table.pendingSync = {};
  table.syncDOMAsync = () => {};
  table.format = (_, arr) => arr;
  table.noSort = true;
  const data = ["Some.Release.2026", "0.000", ""];
  table.rowdata = {
    [HASH]: { data, icon: "Status_Up", attr: {}, enabled: true, fmtdata: data.slice() },
  };
  const tr = table.createRow(data, HASH, "Status_Up", {});
  table.dCont.find("tbody").append(tr);
  tables.trt = table;
  return { table, tr };
}

const firstCell = (tr) => ({
  icons: [...tr.cells[0].querySelectorAll(".stable-icon")].map((el) => el.className),
  text: tr.cells[0].textContent,
});

describe("status icon in the first column", () => {
  beforeEach(() => {
    window.theWebUI.torrents = { [HASH]: {} };
    window.theWebUI.trackers = { [HASH]: [{ group: 0, name: "http://tracker.example.org:2710/announce" }] };
  });

  it("survives tracklabels filling in the Tracker column when Tracker is first", () => {
    const { table, tr } = torrentTable("tracker");
    expect(firstCell(tr).icons).toEqual(["stable-icon Status_Up"]);

    window.theWebUI.rebuildTrackersLabels();
    table.syncDOM();

    expect(firstCell(tr)).toEqual({ icons: ["stable-icon Status_Up"], text: "example.org" });
  });

  it("survives an in-place update of whichever column is first", () => {
    const { table, tr } = torrentTable("ratio");
    table.setValue(HASH, table.getColById("ratio"), "1.250");
    table.syncDOM();
    expect(firstCell(tr)).toEqual({ icons: ["stable-icon Status_Up"], text: "1.250" });

    // A later state change still swaps the icon, and only that one.
    table.setIcon(HASH, "Status_Down");
    table.setValue(HASH, table.getColById("ratio"), "1.500");
    table.syncDOM();
    expect(firstCell(tr)).toEqual({ icons: ["stable-icon Status_Down"], text: "1.500" });
  });

  it("puts no icon into a cell that is not first", () => {
    const { table, tr } = torrentTable("name");
    window.theWebUI.rebuildTrackersLabels();
    table.syncDOM();

    expect(firstCell(tr)).toEqual({ icons: ["stable-icon Status_Up"], text: "Some.Release.2026" });
    const trackerCell = tr.cells[table.getColOrder(table.getColById("tracker"))];
    expect(trackerCell.querySelectorAll(".stable-icon").length).toBe(0);
    expect(trackerCell.textContent).toBe("example.org");
  });
});

test.each([
  ["new second torrent", []],
  ["second torrent cached without status", [{ name: "http://old.example.edu/announce", group: 0 }]],
])("tracklabels keeps details for a selected torrent when a bulk reply arrives later (%s)", (_, cached) => {
  const other = "B".repeat(40);
  const array = (inner) => `<value><array><data>${inner}</data></array></value>`;
  const tracker = (url) => array(`<value><string>${url}</string></value>` + [1, 1, 0, 0, 0, 0, 600, 0]
    .map((n) => `<value><i8>${n}</i8></value>`).join(""));
  const bulk = `<methodResponse><params><param>${array(
    array(array(tracker("http://stale.example.com/announce"))) +
    array(array(tracker("http://second.example.net/announce")))
  )}</param></params></methodResponse>`;
  const parse = (source) => new DOMParser().parseFromString(source, "text/xml");
  const bulkReply = $.Deferred();
  const detailReply = $.Deferred();
  const ajax = jest.spyOn($, "ajax").mockReturnValueOnce(bulkReply).mockReturnValueOnce(detailReply);
  const xhr = { getResponseHeader: () => null };
  document.body.innerHTML = '<span id="ts-label"></span><span id="ts"></span>';
  tables.trk = { updateRows: jest.fn() };
  tables.trt = { getColById: () => 0, setValue() {} };
  Object.assign(theWebUI, {
    systemInfo: { rTorrent: { trackerStatusCommands: ["t.success_counter", "t.failed_counter",
      "t.success_time_last", "t.failed_time_last", "t.error_message", "t.warning_message"] } },
    dID: HASH,
    torrents: { [HASH]: { msg: "", comment: "" }, [other]: {} },
    trackers: cached.length ? { [other]: cached } : {},
  });

  try {
    theWebUI.getAllTrackers([HASH, other]);
    theWebUI.getTrackers(HASH, true);
    detailReply.resolve(parse(readFileSync("js/tracker-status-response.xml", "utf8")), "success", xhr);
    const status = theWebUI.trackers[HASH][0].status;
    const tooltip = $("#ts-label").attr("title");
    expect(status).toMatch(/^Error: /);
    expect(tooltip).toBe("http://tracker.example.invalid/announce — " + status);
    expect($("#ts").text()).toBe("1 of 1 trackers failed");

    bulkReply.resolve(parse(bulk), "success", xhr);
    expect(theWebUI.trackers[HASH][0].status).toBe(status);
    expect($("#ts-label").attr("title")).toBe(tooltip);
    expect(tables.trk.updateRows).toHaveBeenLastCalledWith(theWebUI.trackers[HASH]);
    expect(theWebUI.trackers[other][0].name).toBe("http://second.example.net/announce");
    expect(theWebUI.trackerNames).toEqual(["example.invalid", "example.net"]);
  } finally {
    ajax.mockRestore();
  }
});
