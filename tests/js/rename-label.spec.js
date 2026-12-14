import { readFileSync } from "fs";
import { CategoryList } from "../../js/category-list";

window.$ = require("jquery");

// The torrent menu's Labels submenu offers 'Rename label "<name>"...' when
// every selected torrent carries that same label -- as after a right click on
// a label in the Labels panel, which selects that label's torrents. The
// rename gives every torrent carrying the label the new name in one setlabel
// request. This spec drives the real theWebUI.createMenu for the entry, the
// real theWebUI.renameLabel for the request and the real CategoryList for the
// panel selection, including a list coming back with the new labels.

function run(code) {
  const scriptEl = document.createElement("script");
  scriptEl.textContent = code;
  document.body.appendChild(scriptEl);
}

for (const src of ["../lang/en.js", "../js/common.js", "../js/objects.js", "../js/stable.js"]) {
  run(readFileSync(src, { encoding: "utf-8" }));
}

// What js/webui.js expects to find already defined.
Object.assign(window, {
  theFormatter: {},
  TYPE_STRING: "string",
  TYPE_NUMBER: "number",
  TYPE_PROGRESS: "progress",
  TYPE_PEERS: "peers",
  TYPE_SEEDS: "seeds",
  ALIGN_RIGHT: "right",
  rSpeedGraph: function () {},
  Timer: function () {},
  dStatus: { started: 1, paused: 2, checking: 4, hashing: 8, error: 16 },
});
window.rSpeedGraph.prototype.addData = () => {};
run(
  readFileSync("../js/webui.js", { encoding: "utf-8" }).replace(
    /\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/,
    ""
  )
);

const toMap = (obj) => new Map(Object.entries(obj));

const settings = {
  "webui.category_panels": ["pview", "pstate", "plabel", "psearch"],
  "webui.show_label_path_tree": true,
  "webui.show_empty_path_labels": true,
  "webui.show_labelsize": true,
  "webui.show_view_panel": true,
  "webui.closed_panels": {},
  "webui.open_tegs.keep": false,
  "webui.open_tegs.last": [],
  "webui.selected_labels.keep": false,
  "webui.selected_labels.last": {},
  "webui.selected_labels.views": [],
};

// Labels as rtorrent.js hands them over: already decoded from d.custom1.
const labels = {
  AA: "",
  BB: "Software",
  CC: "Image/Banana",
  DD: "Films d'été",
  EE: "Films d'été",
  FF: "Back\\slash",
  GG: "Software",
  HH: "a$&b",
  II: "",
};

let torrents, list;

// What theWebUI.addTorrents does with a list: count it into a fresh
// statistic, then let the panels follow.
function rescan() {
  const statistic = list.statistic.empty();
  for (const [hash, torrent] of Object.entries(torrents)) {
    statistic.scan(hash, torrent);
  }
  list.statistic = statistic;
  list.syncAfterScan();
}

beforeEach(() => {
  torrents = Object.fromEntries(
    Object.entries(labels).map(([hash, label]) => [
      hash,
      { label, name: hash, state: 1, size: 1 << 20, ul: 0, dl: 0 },
    ])
  );
  list = new CategoryList({
    panelAttribs: {
      pview: { text: "Views" },
      pstate: { text: "State" },
      plabel: { text: "Labels" },
      psearch: { text: "Search" },
    },
    panelLabelAttribs: {
      pview: toMap({ pview_all: { icon: "all", text: "All" } }),
      pstate: toMap({ pstate_all: { icon: "all", text: "All" } }),
      plabel: toMap({
        plabel_all: { icon: "all", text: "All" },
        "-_-_-nlb-_-_-": { icon: "no-label", text: "No label" },
      }),
      psearch: toMap({ psearch_all: { icon: "all", text: "All" } }),
    },
    syncFn: () => {},
    onSelectionChangeFn: () => {},
    onConfigChangeFn: () => {},
    borrowTorrentsFn: () => torrents,
    byteSizeToStringFn: (size) => String(size),
    dStatus: window.dStatus,
    theUILang: window.theUILang,
  });
  list.config(settings);
  rescan();
  theWebUI.torrents = torrents;
  theWebUI.categoryList = list;
});

afterEach(() => {
  jest.restoreAllMocks();
});

describe("the Rename label entry of the Labels submenu", () => {
  let rowSel;

  beforeEach(() => {
    rowSel = {};
    const table = {
      rowSel,
      get selCount() {
        return Object.values(rowSel).filter(Boolean).length;
      },
      getFirstSelected: () => Object.keys(rowSel).find((hash) => rowSel[hash]),
    };
    theWebUI.getTable = () => table;
    theWebUI.settings = { "webui.show_label_path_tree": 1 };
    theWebUI.systemInfo = { rTorrent: { iVersion: 0x908, started: true } };
    theContextMenu.init();
    theContextMenu.clear();
  });

  // Right-click the torrent table with these torrents selected.
  function openMenu(...hashes) {
    for (const hash of hashes) rowSel[hash] = true;
    // A row the user deselected stays in rowSel, set to false.
    rowSel.AA ??= false;
    theWebUI.createMenu(null, theWebUI.getTable("trt").getFirstSelected());
  }

  const entries = () =>
    theContextMenu.obj
      .find("a.menu-cmd")
      .map((ndx, a) => $(a).text())
      .get();

  const renameEntries = () =>
    theContextMenu.obj
      .find("a.menu-cmd")
      .filter((ndx, a) => $(a).text().startsWith("Rename label"));

  it("names the label that every selected torrent carries", () => {
    openMenu("BB", "GG");
    expect(renameEntries().length).toBe(1);
    expect(renameEntries().text()).toBe('Rename label "Software"...');
  });

  it("comes right after Remove Label", () => {
    openMenu("DD", "EE");
    const all = entries();
    expect(all[all.indexOf(theUILang.Remove_label) + 1]).toBe(
      "Rename label \"Films d'été\"..."
    );
  });

  it("is offered for one selected torrent", () => {
    openMenu("FF");
    expect(renameEntries().text()).toBe('Rename label "Back\\slash"...');
  });

  it("opens the dialog for that label", () => {
    const dialog = jest
      .spyOn(theWebUI, "renameLabelDialog")
      .mockImplementation(() => {});
    openMenu("DD", "EE");
    renameEntries().trigger("click");
    expect(dialog).toHaveBeenCalledWith("Films d'été");
  });

  it("shows a name holding replacement patterns as it is", () => {
    openMenu("HH");
    expect(renameEntries().text()).toBe('Rename label "a$&b"...');
  });

  it("is not offered when the selected torrents carry different labels", () => {
    openMenu("BB", "DD");
    expect(renameEntries().length).toBe(0);
    // The rest of the submenu is still there.
    expect(entries()).toContain(theUILang.Remove_label);
  });

  it("is not offered when a selected torrent has no label", () => {
    openMenu("AA", "BB");
    expect(renameEntries().length).toBe(0);
  });

  it("is not offered for torrents without a label", () => {
    openMenu("AA", "II");
    expect(renameEntries().length).toBe(0);
  });

  it("is drawn with nothing to run when setlabel is not allowed", () => {
    jest
      .spyOn(theWebUI, "isTorrentCommandEnabled")
      .mockImplementation((act) => act !== "setlabel");
    openMenu("FF");
    expect(renameEntries().length).toBe(1);
    expect(renameEntries().hasClass("dis")).toBe(true);
  });

  it("is not added a second time by the Labels panel menu", () => {
    list.switchLabel("plabel", "clabel__Software");
    expect(list.contextMenuEntries("plabel", "clabel__Software")).toEqual([]);
  });
});

describe("theWebUI.renameLabel", () => {
  let request;

  beforeEach(() => {
    request = jest.spyOn(theWebUI, "request").mockImplementation(() => {});
  });

  const sentHashesAndValues = () => {
    expect(request).toHaveBeenCalledTimes(1);
    const [qs, callback] = request.mock.calls[0];
    expect(qs.startsWith("?action=setlabel&")).toBe(true);
    expect(qs.endsWith("&list=1")).toBe(true);
    expect(callback[1]).toBe(theWebUI);
    const params = new URLSearchParams(qs.slice(1));
    return [params.getAll("hash"), params.getAll("s"), params.getAll("v"), qs];
  };

  it("relabels every torrent carrying the label, in one request", () => {
    theWebUI.renameLabel("Software", "Apps");
    const [hashes, s, v] = sentHashesAndValues();
    expect(hashes).toEqual(["BB", "GG"]);
    expect(s).toEqual(["label", "label"]);
    expect(v).toEqual(["Apps", "Apps"]);
  });

  it("also relabels the torrents the table hides or leaves unselected", () => {
    // A search or the State panel shows only BB, and only BB is selected.
    theWebUI.getTable = () => ({ rowSel: { BB: true }, selCount: 1 });
    theWebUI.renameLabel("Software", "Apps");
    expect(sentHashesAndValues()[0]).toEqual(["BB", "GG"]);
  });

  it("does not touch the labels below a path label", () => {
    torrents.JJ = { ...torrents.CC, label: "Image" };
    theWebUI.renameLabel("Image", "Pictures");
    const [hashes] = sentHashesAndValues();
    expect(hashes).toEqual(["JJ"]);
  });

  it("encodes the new name as setLabel does", () => {
    theWebUI.renameLabel("Software", "Été d'après \\ x%y");
    const [, , v, qs] = sentHashesAndValues();
    expect(v).toEqual(["Été d'après \\ x%y", "Été d'après \\ x%y"]);
    expect(qs).toContain("&v=" + encodeURIComponent("Été d'après \\ x%y"));
    expect(qs).toContain("&v=%C3%89t%C3%A9%20d'apr%C3%A8s%20%5C%20x%25y");
  });

  it("renames a label with a quote, an accent or a backslash", () => {
    theWebUI.renameLabel("Films d'été", "Films");
    expect(sentHashesAndValues()[0]).toEqual(["DD", "EE"]);
    request.mockClear();
    theWebUI.renameLabel("Back\\slash", "Slash");
    expect(sentHashesAndValues()[0]).toEqual(["FF"]);
  });

  it("cleans the new name up as createLabel does", () => {
    theWebUI.renameLabel("Software", '  say "hi"  ');
    expect(sentHashesAndValues()[2]).toEqual(["say 'hi'", "say 'hi'"]);
  });

  it("sends nothing for an empty or unchanged name", () => {
    for (const to of ["", "   ", "Software", " Software "]) {
      theWebUI.renameLabel("Software", to);
    }
    expect(request).not.toHaveBeenCalled();
  });

  it("sends nothing when no torrent carries the label any more", () => {
    theWebUI.renameLabel("Gone", "Apps");
    expect(request).not.toHaveBeenCalled();
  });

  it("merges into a label that already exists", () => {
    theWebUI.renameLabel("Films d'été", "Software");
    const [hashes, , v] = sentHashesAndValues();
    expect(hashes).toEqual(["DD", "EE"]);
    expect(v).toEqual(["Software", "Software"]);
  });

  // The answer to the setlabel request: the list, now with the new labels.
  function answer() {
    const [, [onComplete, self]] = request.mock.calls[0];
    const received = jest
      .spyOn(theWebUI, "receiveTorrents")
      .mockImplementation(() => rescan());
    onComplete.apply(self, ["the list"]);
    expect(received).toHaveBeenCalledWith("the list");
  }

  it("keeps the renamed label selected once the list comes back", () => {
    list.switchLabel("plabel", "clabel__Films d'été");
    theWebUI.renameLabel("Films d'été", "Films");
    expect(list.selection.ids("plabel")).toEqual(["clabel__Films d'été"]);
    torrents.DD.label = torrents.EE.label = "Films";
    answer();
    expect(list.selection.ids("plabel")).toEqual(["clabel__Films"]);
  });

  it("keeps it selected when a periodic list arrives before the answer", () => {
    list.switchLabel("plabel", "clabel__Films d'été");
    theWebUI.renameLabel("Films d'été", "Films");
    // A list rTorrent sent before the rename: the old labels still.
    rescan();
    torrents.DD.label = torrents.EE.label = "Films";
    answer();
    expect(list.selection.ids("plabel")).toEqual(["clabel__Films"]);
  });

  it("keeps the merged label selected once the list comes back", () => {
    list.switchLabel("plabel", "clabel__Films d'été");
    theWebUI.renameLabel("Films d'été", "Software");
    torrents.DD.label = torrents.EE.label = "Software";
    answer();
    expect(list.selection.ids("plabel")).toEqual(["clabel__Software"]);
  });

  it("leaves the selection alone when the label was not selected", () => {
    list.switchLabel("plabel", "clabel__Software");
    theWebUI.renameLabel("Films d'été", "Films");
    torrents.DD.label = torrents.EE.label = "Films";
    answer();
    expect(list.selection.ids("plabel")).toEqual(["clabel__Software"]);
  });

  it("leaves a selection of several labels to the list", () => {
    list.switchLabel("plabel", "clabel__Films d'été");
    list.switchLabel("plabel", "clabel__Software", true);
    theWebUI.renameLabel("Films d'été", "Films");
    torrents.DD.label = torrents.EE.label = "Films";
    answer();
    // The old name leaves the selection with the list; the others stay.
    expect(list.selection.ids("plabel")).toEqual(["clabel__Software"]);
  });

  it("leaves a selection changed before the answer alone", () => {
    list.switchLabel("plabel", "clabel__Films d'été");
    theWebUI.renameLabel("Films d'été", "Films");
    list.switchLabel("plabel", "clabel__Software");
    torrents.DD.label = torrents.EE.label = "Films";
    answer();
    expect(list.selection.ids("plabel")).toEqual(["clabel__Software"]);
  });
});
