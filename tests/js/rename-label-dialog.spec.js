import { readFileSync } from "fs";

// The Rename label dialog: built lazily by makeContent(), opened by
// theWebUI.renameLabelDialog() with the label's current name, and confirmed
// with OK or Enter, which hands the label and the typed name to
// theWebUI.renameLabel(). This drives the real js/content.js dialog and the
// real js/webui.js entry points; only the request itself is replaced.

window.$ = window.jQuery = require("jquery");
// jsdom has no ResizeObserver; theDialogManager only observes dialog sizes.
window.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

function run(code) {
  const scriptEl = document.createElement("script");
  scriptEl.textContent = code;
  document.body.appendChild(scriptEl);
}

document.body.innerHTML = '<div id="dialog-container"></div>';
for (const src of ["../lang/en.js", "../js/common.js", "../js/objects.js", "../js/stable.js", "../js/content.js"]) {
  run(readFileSync(src, { encoding: "utf-8" }));
}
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
run(
  readFileSync("../js/webui.js", { encoding: "utf-8" }).replace(
    /\n\$\(document\)\.ready\(function\(\)\n\{[\s\S]*?\n\}\);\s*$/,
    ""
  )
);
// makeContent() ends by building the settings window, which this test leaves out.
window.theOptionsWindow = { init: () => {} };
theWebUI.settings = {};
theWebUI.save = () => {};
theWebUI.upRateMenu = () => {};
theWebUI.downRateMenu = () => {};
makeContent();

let rename;
beforeEach(() => {
  rename = jest.spyOn(theWebUI, "renameLabel").mockImplementation(() => {});
});
afterEach(() => {
  theDialogManager.hide("dlgRenameLabel");
  jest.restoreAllMocks();
});

const input = () => $("#txtRenameLabel");
const shown = () => theDialogManager.visible.includes("dlgRenameLabel");

describe("the Rename label dialog", () => {
  it("opens filled with the label's current name", () => {
    theWebUI.renameLabelDialog("Films d'été");
    expect(document.getElementById("dlgRenameLabel")).not.toBeNull();
    expect(input().val()).toBe("Films d'été");
    expect(shown()).toBe(true);
  });

  it("hands the label and the typed name to renameLabel on OK, and closes", () => {
    theWebUI.renameLabelDialog("Films d'été");
    input().val("Cinéma");
    $("#dlgRenameLabel .OK").trigger("click");
    expect(rename).toHaveBeenCalledTimes(1);
    expect(rename).toHaveBeenCalledWith("Films d'été", "Cinéma");
    expect(shown()).toBe(false);
  });

  it("renames the label it was last opened for", () => {
    theWebUI.renameLabelDialog("Software");
    $("#dlgRenameLabel .Cancel").trigger("click");
    theWebUI.renameLabelDialog("Back\\slash");
    input().val("Slash");
    $("#dlgRenameLabel .OK").trigger("click");
    expect(rename).toHaveBeenCalledWith("Back\\slash", "Slash");
  });

  it("confirms with Enter", () => {
    theWebUI.renameLabelDialog("Software");
    input().val("Apps");
    const enter = $.Event("keypress", { keyCode: 13, which: 13 });
    input().trigger(enter);
    expect(rename).toHaveBeenCalledWith("Software", "Apps");
  });

  it("sends nothing on Cancel", () => {
    theWebUI.renameLabelDialog("Software");
    input().val("Apps");
    $("#dlgRenameLabel .Cancel").trigger("click");
    expect(rename).not.toHaveBeenCalled();
    expect(shown()).toBe(false);
  });
});
