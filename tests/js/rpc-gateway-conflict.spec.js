import { readFileSync } from "fs";

window.jQuery = window.$ = require("jquery");

function run(code) {
  const scriptEl = document.createElement("script");
  scriptEl.textContent = code;
  document.body.appendChild(scriptEl);
}

function load(src) {
  run(readFileSync(src, { encoding: "utf-8" }));
}

for (const src of [
  "../lang/en.js",
  "../js/common.js",
  "../plugins/_noty/jquery.noty.js",
  "../js/objects.js",
  "../js/stable.js",
]) {
  load(src);
}

// What js/webui.js expects to find already defined, reduced to what loading
// it needs.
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

// php/getplugins.php writes theWebUI.reportRPCGatewayConflict([...names]) into
// the script it serves when two or more enabled plugins declare
// "plugin.gateway: yes"; this is what the page does with it.
describe("the notice of more than one enabled RPC gateway", () => {
  beforeEach(() => {
    $(".noty_bar").remove();
    $("#lcont").remove();
    $("body").append('<div id="lcont"></div>');
  });

  it("shows an error naming every enabled gateway", () => {
    const realNoty = window.noty;
    const types = [];
    window.noty = (msg, status, noTime) => {
      types.push(status);
      return realNoty(msg, status, noTime);
    };
    try {
      theWebUI.reportRPCGatewayConflict(["gateway-a", "gateway-b"]);
    } finally {
      window.noty = realNoty;
    }

    expect(types).toEqual(["error"]);
    expect($(".noty_bar")).toHaveLength(1);
    expect($(".noty_text").text()).toBe(theUILang.rpcGatewayConflict + " (gateway-a, gateway-b)");
  });

  it("says what to do about it", () => {
    expect(theUILang.rpcGatewayConflict).toContain("Enable exactly one");
    expect(theUILang.rpcGatewayConflict).toContain("conf/plugins.ini");
  });

  it("keeps the notice in the log tab too", () => {
    theWebUI.reportRPCGatewayConflict(["gateway-a", "gateway-b", "gateway-c"]);

    expect($("#lcont").text()).toContain(theUILang.rpcGatewayConflict + " (gateway-a, gateway-b, gateway-c)");
  });

  it("shows a plugin directory name as text, never as markup", () => {
    theWebUI.reportRPCGatewayConflict(["<img src=x onerror=window.__ran=1>", "gateway-b"]);

    expect($(".noty_text img")).toHaveLength(0);
    expect($(".noty_text").text()).toContain("<img src=x onerror=window.__ran=1>, gateway-b");
    expect(window.__ran).toBeUndefined();
  });
});
