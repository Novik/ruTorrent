import { readFileSync } from "fs";

const source = readFileSync("../plugins/trafic/init.js", "utf8");

function extract(needle) {
  const start = source.indexOf(needle);
  if (start < 0) throw new Error(`Missing ${needle}`);
  let depth = 0;
  let index = source.indexOf("{", start);
  for (; index < source.length; index++) {
    if (source[index] === "{") depth++;
    else if (source[index] === "}" && --depth === 0) break;
  }
  return source.slice(start, index + 1) + ";";
}

let plugin;
let ui;
let graph;

beforeEach(() => {
  jest.useFakeTimers();
  graph = { create: jest.fn(), resize: jest.fn() };
  ui = { resizeLeft: jest.fn(), resizeTop: jest.fn() };
  ui.resize = () => { ui.resizeLeft(200); ui.resizeTop(null, 300); };
  const schedule = global.setTimeout;
  global.setTimeout = (callback, ...args) => schedule(typeof callback === "string" ? () => ui.resize() : callback, ...args);
  plugin = { enabled: true, allStuffLoaded: false, canChangeTabs: () => true, attachPageToTabs: jest.fn() };
  const jquery = () => ({ attr() { return this; }, addClass() { return this; }, append() { return this; }, text() { return this; }, val() { return this; }, prop() { return this; }, 0: {} });
  new Function("theWebUI", "plugin", "$", "theTabs", "theUILang", "rTraficGraph",
    `plugin.resizeLeft = theWebUI.resizeLeft;\n${extract("theWebUI.resizeLeft = function(w)")}
     plugin.resizeTop = theWebUI.resizeTop;\n${extract("theWebUI.resizeTop = function(w, h)")}
     ${extract("plugin.onLangLoaded = function()")}`
  )(ui, plugin, jquery, { onShow: jest.fn() }, {}, function () { return graph; });
});

afterEach(() => jest.useRealTimers());

it("does not schedule repeated resizes while the graph is absent", () => {
  ui.resize();
  expect(plugin.resizeLeft).toHaveBeenCalledWith(200);
  expect(plugin.resizeTop).toHaveBeenCalledWith(null, 300);
  jest.advanceTimersByTime(5000);
  expect(jest.getTimerCount()).toBe(0);
});

it("resizes the graph when the language callback creates it", () => {
  plugin.onLangLoaded();
  expect(graph.create).toHaveBeenCalledTimes(1);
  expect(graph.resize).toHaveBeenCalledTimes(2);
  expect(jest.getTimerCount()).toBe(0);
});

it("does not resize a graph belonging to a disabled plugin", () => {
  ui.trafGraph = graph;
  plugin.enabled = false;
  ui.resize();
  expect(graph.resize).not.toHaveBeenCalled();
});
