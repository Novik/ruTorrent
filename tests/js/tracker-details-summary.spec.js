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

const HASH = "C".repeat(40);
const OTHER = "D".repeat(40);
const STATUS = ["t.success_counter", "t.failed_counter", "t.success_time_last", "t.failed_time_last"];
const MESSAGES = ["t.error_message", "t.warning_message"];
const HTTP = 1;
const DHT = 3;

// Rows in the order gettrackersResponse reads them, status getters appended.
const row = (url, type, enabled, status) => [url, type, enabled, 0, 0, 0, 0, 600, 0, ...status];
const working = (url, type = HTTP) => row(url, type, 1, [1, 0, 240, 0, "", ""]);
const failing = (url, error) => row(url, HTTP, 1, [0, 1, 0, 240, error, ""]);
const warned = (url, warning) => row(url, HTTP, 1, [1, 0, 240, 0, "", warning]);
const idle = (url) => row(url, HTTP, 1, [0, 0, 0, 0, "", ""]);
const disabled = (url) => row(url, HTTP, 0, [0, 1, 0, 240, "offline", ""]);

const GOOD = "http://good.invalid/announce";
const BAD = "http://bad.invalid/announce";
const WARN = "udp://warn.invalid:6969/announce";
const IDLE = "http://idle.invalid/announce";
const OFF = "http://off.invalid/announce";

function load(rows, msg = "") {
  theWebUI.torrents[HASH].msg = msg;
  const stub = new rTorrentStub("?action=gettrackers&hash=" + HASH);
  theWebUI.addTrackers(stub.gettrackersResponse(rows));
}

const title = (selector) => $(selector).attr("title");

// The General tab's tracker fields and their labels, as index.html declares them.
const page = new DOMParser().parseFromString(readFileSync("../index.html", "utf8"), "text/html");
const FIELDS = ["tu-label", "tu", "ts-label", "ts"].map((id) => page.getElementById(id)?.outerHTML ?? "").join("");

beforeEach(() => {
  document.body.innerHTML = FIELDS;
  theWebUI.systemInfo = { rTorrent: { trackerStatusCommands: [...STATUS, ...MESSAGES] } };
  theWebUI.getTable = () => ({ updateRows() {}, clearRows() {} });
  theWebUI.dID = HASH;
  theWebUI.trackerRequest = null;
  theWebUI.trackers = {};
  theWebUI.torrents = {
    [HASH]: { msg: "", comment: "", tracker_size: 0 },
    [OTHER]: { msg: "", comment: "", tracker_size: 0 },
  };
});

describe("General tab tracker status summary", () => {
  test("shows a non-empty d.message unchanged, ahead of any summary", () => {
    load([failing(BAD, "offline"), working(GOOD)], "Tracker: [see https://tracker.invalid/help]");
    expect($("#ts").text()).toBe("Tracker: [see https://tracker.invalid/help]");
    expect($("#ts a").attr("href")).toBe("https://tracker.invalid/help");
  });

  test("reports errors first, counting only enabled real trackers", () => {
    load([
      failing(BAD, "offline"), warned(WARN, "slow down"), working(GOOD),
      disabled(OFF), working("dht://", DHT),
    ]);
    expect($("#ts").text()).toBe("1 of 3 trackers failed");
  });

  test("reports warnings when no tracker failed", () => {
    load([working(GOOD), warned(WARN, "slow down"), disabled(OFF), working("dht://", DHT)]);
    expect($("#ts").text()).toBe("Warning on 1 of 2 trackers");
  });

  test("reports working trackers when every polled tracker succeeded", () => {
    load([working(GOOD), idle(IDLE), disabled(OFF), working("dht://", DHT)]);
    expect($("#ts").text()).toBe("Working: 1 of 2 trackers");
  });

  test("reports the not-announced status when no counted tracker was polled", () => {
    load([idle(IDLE), idle(GOOD)]);
    expect($("#ts").text()).toBe("Not announced");
    load([idle(IDLE), disabled(OFF)]);
    expect($("#ts").text()).toBe("Not announced");
  });

  test("does not count the DHT pseudo-tracker but lists it with its status", () => {
    load([idle(IDLE), working("dht://", DHT)]);
    expect($("#ts").text()).toBe("Not announced");
    expect(title("#ts")).toBe(IDLE + " — Not announced\ndht:// — Working");
  });

  test("leaves the field empty for DHT-only torrents while still listing DHT in tooltips", () => {
    load([failing(BAD, "offline")]);
    load([working("dht://", DHT)]);
    expect($("#ts").text()).toBe("");
    expect(title("#ts")).toBe("dht:// — Working");
    expect(title("#tu")).toBe("dht:// — Working");
  });

  test("reports Disabled when every non-DHT tracker is disabled", () => {
    load([disabled(OFF), working("dht://", DHT)]);
    expect($("#ts").text()).toBe("Disabled");
    expect(title("#ts")).toBe(OFF + " — Disabled\ndht:// — Working");
    load([disabled(OFF)]);
    expect($("#ts").text()).toBe("Disabled");
  });

  test("renders summary text without parsing HTML markup", () => {
    const original = theUILang.trkFailedSummary;
    theUILang.trkFailedSummary = "<b>%1</b> of %2 failed";
    try {
      load([failing(BAD, "offline")]);
      expect($("#ts").text()).toBe("<b>1</b> of 1 failed");
      expect($("#ts b")).toHaveLength(0);
    } finally {
      theUILang.trkFailedSummary = original;
    }
  });

  test("leaves the field to d.message when the daemon reports no tracker status", () => {
    load([failing(BAD, "offline")]);
    theWebUI.systemInfo.rTorrent.trackerStatusCommands = [];
    load([[GOOD, HTTP, 1, 0, 0, 0, 0, 600, 0]]);
    expect($("#ts").text()).toBe("");
    expect(title("#ts")).toBe(GOOD);
    expect(title("#tu")).toBe(GOOD);
  });
});

describe("General tab tracker tooltips", () => {
  test("list every tracker with its status on the URL and status fields and labels", () => {
    load([failing(BAD, "<b>offline</b>"), warned(WARN, "slow down"), working(GOOD), disabled(OFF)]);
    const lines = [
      BAD + " — Error: <b>offline</b>",
      WARN + " — Warning: slow down",
      GOOD + " — Working",
      OFF + " — Disabled",
    ].join("\n");
    for (const selector of ["#tu", "#tu-label", "#ts", "#ts-label"])
      expect(title(selector)).toBe(lines);
  });

  test("put d.message on the first line of the status tooltip only", () => {
    load([working(GOOD)], "Tracker: [rate limited]");
    expect(title("#ts")).toBe("Tracker: [rate limited]\n" + GOOD + " — Working");
    expect(title("#ts-label")).toBe(title("#ts"));
    expect(title("#tu")).toBe(GOOD + " — Working");
  });

  test("follow the selected torrent and are removed on a torrent change", () => {
    load([working(GOOD)]);
    theWebUI.dID = OTHER;
    theWebUI.updateDetails();
    for (const selector of ["#tu", "#tu-label", "#ts", "#ts-label"])
      expect(title(selector)).toBeUndefined();
    expect($("#ts").text()).toBe("");

    theWebUI.torrents[OTHER].msg = "Tracker: [down]";
    theWebUI.updateDetails();
    expect(title("#ts")).toBe("Tracker: [down]");
    expect(title("#tu")).toBeUndefined();

    theWebUI.dID = HASH;
    theWebUI.updateDetails();
    expect(title("#tu")).toBe(GOOD + " — Working");
    theWebUI.clearDetails();
    for (const selector of ["#tu", "#tu-label", "#ts", "#ts-label"])
      expect(title(selector)).toBeUndefined();
    expect($("#ts").text()).toBe("");
  });
});
